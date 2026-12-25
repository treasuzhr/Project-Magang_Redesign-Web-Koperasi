<?php

namespace Tests\Feature;

use App\AdminLoans;
use App\AdminOrders;
use App\AdminSavings;
use App\AdminSavingsWithdrawal;
use App\Events\MemberDataChanged;
use App\Models\Anggota;
use App\Models\Pesanan;
use App\Models\Pinjaman;
use App\Models\PinjamanJenis;
use App\Models\User;
use App\SavingsCsvImporter;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MemberRealtimeTest extends TestCase
{
    use RefreshDatabase;

    private function member(): Anggota
    {
        return Anggota::factory()->create([
            'user_id' => User::factory()->create(['role' => 'anggota', 'must_change_password' => false])->id,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
    }

    private function order(Anggota $member, string $code): Pesanan
    {
        return $member->pesanans()->create(['kode' => $code, 'status' => 'baru', 'total' => 14000, 'tanggal' => now()]);
    }

    private function loan(Anggota $member, string $code): Pinjaman
    {
        $kind = PinjamanJenis::firstOrCreate(['kode' => 'usipa'], [
            'nama' => 'Unit Simpan Pinjam', 'bunga_persen_per_bulan' => 1, 'plafon_maks' => 5000000, 'tenor_maks' => 12,
        ]);

        return $member->pinjamans()->create([
            'pinjaman_jenis_id' => $kind->id, 'kode' => $code, 'jumlah' => 1000000,
            'tenor_bulan' => 2, 'bunga_persen_per_bulan' => 1, 'metode_bayar' => 'potong_gaji',
            'status' => 'diajukan', 'tanggal_pengajuan' => today(),
        ]);
    }

    private function assertEvents(array $expected): void
    {
        $actual = Event::dispatched(MemberDataChanged::class)->map(function (array $arguments): array {
            $event = $arguments[0];
            $this->assertInstanceOf(ShouldBroadcastNow::class, $event);
            $this->assertInstanceOf(PrivateChannel::class, $event->broadcastOn());
            $this->assertSame('data.changed', $event->broadcastAs());

            return [$event->broadcastOn()->name, $event->broadcastWith()];
        })->all();

        $this->assertSame(array_map(
            fn (array $data): array => ['private-anggota.'.$data[0], ['type' => $data[1], 'id' => $data[2]]],
            $expected,
        ), $actual);
    }

    public function test_order_events_wait_for_commit_and_do_not_publish_on_rollback(): void
    {
        Event::fake([MemberDataChanged::class]);
        $member = $this->member();
        $other = $this->member();
        $order = $this->order($member, 'PESANAN-UJI');
        $cancelled = $this->order($other, 'PESANAN-BATAL');
        $this->actingAs(User::factory()->create(['role' => 'admin_market', 'must_change_password' => false]));
        $service = app(AdminOrders::class);

        DB::beginTransaction();
        try {
            $service->transition($order, 'diproses');
            Event::assertNotDispatched(MemberDataChanged::class);
        } finally {
            DB::rollBack();
        }
        Event::assertNotDispatched(MemberDataChanged::class);
        $this->assertSame('baru', $order->fresh()->status);

        foreach (['diproses', 'siap', 'selesai'] as $status) {
            $service->transition($order, $status);
        }
        $service->transition($cancelled, 'batal');
        $this->assertEvents([
            [$member->id, 'order.diproses', $order->id],
            [$member->id, 'order.siap', $order->id],
            [$member->id, 'order.selesai', $order->id],
            [$other->id, 'order.batal', $cancelled->id],
        ]);
    }

    public function test_loan_status_and_payments_publish_once_per_workflow_operation(): void
    {
        Event::fake([MemberDataChanged::class]);
        $member = $this->member();
        $loan = $this->loan($member, 'PINJAMAN-UJI');
        $rejected = $this->loan($member, 'PINJAMAN-TOLAK');
        $this->actingAs($this->admin());
        $service = app(AdminLoans::class);
        $this->approveLoan($loan);
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));
        $service->disburse($loan);
        $installments = $loan->angsurans()->orderBy('angsuran_ke')->pluck('id')->all();
        $service->markPaid($loan, [$installments[0]], today()->toDateString());
        $service->markPaid($loan, [$installments[1]], today()->toDateString());
        $service->reject($rejected, 'Catatan internal tes');
        $this->assertEvents([
            [$member->id, 'loan.berkas-lengkap', $loan->id],
            [$member->id, 'loan.disetujui', $loan->id],
            [$member->id, 'loan.berjalan', $loan->id],
            [$member->id, 'loan.angsuran-dibayar', $loan->id],
            [$member->id, 'loan.lunas', $loan->id],
            [$member->id, 'loan.ditolak', $rejected->id],
        ]);
    }

    public function test_savings_and_withdrawal_events_keep_amounts_and_notes_out_of_the_payload(): void
    {
        Event::fake([MemberDataChanged::class]);
        $member = $this->member();
        $this->actingAs($this->admin());
        $savings = app(AdminSavings::class);
        $deposit = $savings->record([
            'anggota_id' => $member->id, 'jenis' => 'sukarela', 'tipe' => 'setor',
            'nominal' => 90000, 'tanggal' => today()->toDateString(), 'keterangan' => 'Catatan transaksi tes',
        ]);
        $approved = $member->pengajuanTarikSimpanans()->create([
            'nominal' => 20000, 'status' => 'menunggu', 'tanggal_pengajuan' => today(), 'request_token' => str_repeat('a', 40),
        ]);
        $rejected = $member->pengajuanTarikSimpanans()->create([
            'nominal' => 10000, 'status' => 'menunggu', 'tanggal_pengajuan' => today(), 'request_token' => str_repeat('b', 40),
        ]);
        $withdrawals = app(AdminSavingsWithdrawal::class);
        $admin = auth()->user();
        $this->actingAs($this->loanUnitHead());
        $withdrawals->approve($approved, 'Catatan persetujuan');
        $withdrawals->reject($rejected, 'Catatan penolakan');
        $this->actingAs($admin);
        $correction = $savings->correct($approved->transaksiSimpanan()->sole(), 'Alasan koreksi tes');

        $this->assertEvents([
            [$member->id, 'savings.dicatat', $deposit->id],
            [$member->id, 'withdrawal.disetujui', $approved->id],
            [$member->id, 'withdrawal.ditolak', $rejected->id],
            [$member->id, 'savings.dikoreksi', $correction->id],
        ]);
    }

    public function test_savings_import_sends_one_notification_to_each_affected_member(): void
    {
        Storage::fake('local');
        Event::fake([MemberDataChanged::class]);
        $member = $this->member();
        $other = $this->member();
        $this->actingAs($this->loanUnitHead());
        $row = fn (Anggota $owner, int $number): array => [
            'row' => $number,
            'data' => [
                'anggota_id' => $owner->id, 'nip' => $owner->user->nip, 'jenis' => 'sukarela',
                'nominal' => 1000 * $number, 'tanggal' => today()->toDateString(), 'keterangan' => 'Impor tes',
            ],
        ];
        $importer = app(SavingsCsvImporter::class);
        $token = $importer->storePreview(['valid' => [$row($member, 2), $row($other, 3), $row($member, 4)], 'errors' => []]);
        $this->assertSame(3, $importer->confirm($token)['created']);
        $this->assertEvents([
            [$member->id, 'savings.diimpor', $member->simpananTransaksis()->max('id')],
            [$other->id, 'savings.diimpor', $other->simpananTransaksis()->sole()->id],
        ]);
    }

    public function test_only_the_active_member_can_authorize_their_own_channel(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'reverb-test-key',
            'broadcasting.connections.reverb.secret' => 'reverb-test-secret',
            'broadcasting.connections.reverb.app_id' => 'reverb-test-app',
        ]);
        require base_path('routes/channels.php');

        $member = $this->member();
        $other = $this->member();
        $payload = fn (Anggota $owner): array => ['channel_name' => 'private-anggota.'.$owner->id, 'socket_id' => '123.456'];
        $path = '/anggota/broadcasting/auth';
        $this->postJson($path, $payload($member))->assertUnauthorized();
        $lastActivity = now()->subMinute()->timestamp;
        $this->actingAs($member->user)->withSession([
            'auth_session_started_at' => $lastActivity, 'auth_last_activity_at' => $lastActivity,
        ])->postJson($path, $payload($member))->assertOk()->assertJsonStructure(['auth'])
            ->assertSessionHas('auth_last_activity_at', $lastActivity);
        $this->postJson($path, $payload($other))->assertForbidden();
        $this->postJson($path, ['channel_name' => 'private-admin.antrean', 'socket_id' => '123.456'])->assertForbidden();
        $this->actingAs($this->admin())->postJson($path, $payload($member))->assertForbidden();
        $this->postJson('/broadcasting/auth', $payload($member))->assertForbidden();
    }

    public function test_partial_pages_keep_normal_ownership_pagination_and_the_withdrawal_form(): void
    {
        $this->withoutVite();
        $member = $this->member();
        $other = $this->member();
        $ownOrder = $this->order($member, 'PESANAN-SENDIRI');
        $foreignOrder = $this->order($other, 'PESANAN-ANGGOTA-LAIN');
        $ownLoan = $this->loan($member, 'PINJAMAN-SENDIRI');
        $foreignLoan = $this->loan($other, 'PINJAMAN-ANGGOTA-LAIN');
        $this->actingAs($member->user);
        $this->get('/anggota/simpanan/tarik')->assertOk()
            ->assertSee('data-savings-withdrawal-form', false)
            ->assertSee('data-member-channel="anggota.'.$member->id.'"', false);
        $token = session('savings_withdrawal_form_token');
        $header = ['X-Member-Refresh' => '1'];

        $this->get('/anggota/simpanan/tarik', $header)->assertOk()->assertHeader('X-Member-Refresh', '1')
            ->assertSee('data-member-region="withdrawal-balance"', false)
            ->assertSee('data-member-region="withdrawal-history"', false)
            ->assertDontSee('data-savings-withdrawal-form', false)->assertSessionHas('savings_withdrawal_form_token', $token);
        $this->get('/anggota/pesanan?status=baru&per_page=25', $header)->assertOk()
            ->assertSee('name="status" value="baru"', false)->assertSee('value="25" selected', false)
            ->assertSee('data-member-region="orders-table"', false)->assertDontSee('member-sidebar', false);

        foreach ([
            '/anggota' => 'dashboard-savings',
            '/anggota/simpanan/sukarela' => 'savings-table',
            '/anggota/simpanan/sukarela/'.today()->year => 'savings-detail',
            '/anggota/pinjaman' => 'active-loans',
            '/anggota/pinjaman/riwayat' => 'loan-history',
            '/anggota/pinjaman/'.$ownLoan->id => 'loan-installments',
            '/anggota/pesanan/'.$ownOrder->id => 'order-status',
        ] as $path => $region) {
            $this->get($path, $header)->assertOk()->assertHeader('X-Member-Refresh', '1')
                ->assertSee('data-member-region="'.$region.'"', false)
                ->assertDontSee('data-member-realtime=', false);
        }
        $this->get('/anggota/pesanan/'.$foreignOrder->id, $header)->assertNotFound();
        $this->get('/anggota/pinjaman/'.$foreignLoan->id, $header)->assertNotFound();
        $this->get('/anggota/ubah-password', $header)->assertOk()->assertHeaderMissing('X-Member-Refresh');
        $this->get('/anggota/pinjaman/ajukan', $header)->assertOk()->assertHeaderMissing('X-Member-Refresh');
        $this->get('/anggota/ubah-avatar', $header)->assertOk()->assertHeaderMissing('X-Member-Refresh');
    }

    public function test_fragments_keep_the_shop_link_and_show_current_order_and_loan_status(): void
    {
        $this->withoutVite();
        $member = $this->member();
        $this->actingAs($member->user);
        $this->get('/anggota/pesanan')->assertOk();
        $headers = ['X-Member-Refresh' => '1'];

        $this->get('/anggota/pesanan', $headers)->assertOk()
            ->assertSeeHtml('data-member-region="orders-table"')->assertSeeHtml('data-orders-shop');

        $order = $this->order($member, 'PESANAN-UJI');
        $this->get('/anggota/pesanan', $headers)->assertOk()
            ->assertSeeHtml('data-member-region="orders-table"')->assertDontSeeHtml('data-orders-shop');
        $this->get('/anggota/pesanan/'.$order->id, $headers)->assertOk()
            ->assertSeeHtml('data-member-region="order-cancel"')->assertSeeHtml('data-order-cancel-open');
        $order->update(['status' => 'diproses']);
        $this->get('/anggota/pesanan/'.$order->id, $headers)->assertOk()
            ->assertSeeHtml('data-member-region="order-cancel"')->assertDontSeeHtml('data-order-cancel-open');

        $loan = $this->loan($member, 'PINJAMAN-UJI');
        $loan->update(['status' => 'ditolak']);
        $this->get('/anggota/pinjaman/'.$loan->id, $headers)->assertOk()
            ->assertSeeHtml('data-member-region="loan-status"')->assertSeeHtml('data-member-region="loan-summary"')->assertSee('Ditolak');
    }

    public function test_background_requests_enforce_both_session_limits_without_renewing_activity(): void
    {
        $this->withoutVite();
        $this->freezeTime();
        $user = $this->member()->user;
        $lastActivity = now()->subMinutes(119)->timestamp;
        $this->actingAs($user)->withSession(['auth_session_started_at' => $lastActivity, 'auth_last_activity_at' => $lastActivity]);
        $this->getJson('/anggota/realtime/sesi')->assertNoContent()->assertSessionHas('auth_last_activity_at', $lastActivity);
        $this->get('/anggota/pesanan', ['X-Member-Refresh' => '1'])->assertOk()->assertSessionHas('auth_last_activity_at', $lastActivity);
        $this->travel(1)->minutes();
        $this->get('/anggota/pesanan', ['X-Member-Refresh' => '1'])->assertUnauthorized();
        $this->assertGuest();

        $this->actingAs($user)->withSession([
            'auth_session_started_at' => now()->subHours(8)->timestamp,
            'auth_last_activity_at' => now()->subMinute()->timestamp,
        ])->getJson('/anggota/realtime/sesi')->assertUnauthorized();
        $this->assertGuest();
    }
}
