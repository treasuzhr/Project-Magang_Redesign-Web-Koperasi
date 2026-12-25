<?php

namespace Tests\Feature;

use App\Events\AdminQueueCreated;
use App\Filament\Resources\Pesanans\Pages\ListPesanans;
use App\Filament\Widgets\AdminActions;
use App\Models\Anggota;
use App\Models\PengajuanTarikSimpanan;
use App\Models\Pesanan;
use App\Models\Pinjaman;
use App\Models\PinjamanJenis;
use App\Models\Produk;
use App\Models\SimpananTransaksi;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\Broadcaster;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminQueueBroadcastTest extends TestCase
{
    use RefreshDatabase;

    private function member(): Anggota
    {
        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['must_change_password' => false])->id]);
        $this->actingAs($member->user);

        return $member;
    }

    private function checkout(): void
    {
        $product = Produk::create(['nama' => 'Produk uji', 'harga' => 15000, 'stok' => 1]);
        $token = str_repeat('a', 40);
        $this->withSession(['checkout.token' => $token])->post('/checkout', [
            'checkout_token' => $token,
            'items' => [['id' => $product->id, 'qty' => 1]],
            'catatan' => 'Catatan pribadi',
        ])->assertRedirect(route('anggota.pesanan.detail', ['id' => Pesanan::sole()->id]));
    }

    public function test_requests_broadcast_exactly_the_public_queue_fields_on_the_private_channel(): void
    {
        Event::fake([AdminQueueCreated::class]);
        $member = $this->member();
        $this->checkout();

        $member->simpananTransaksis()->create([
            'jenis' => SimpananTransaksi::SUKARELA_NABUNG, 'tipe' => 'setor', 'nominal' => 25000,
            'tanggal' => today(), 'sumber' => 'manual',
        ]);
        $token = str_repeat('b', 40);
        $this->withSession(['savings_withdrawal_form_token' => $token]);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->post('/anggota/simpanan/tarik', ['jumlah' => '10.000', 'form_token' => $token, 'sumber_saldo' => SimpananTransaksi::SUKARELA_NABUNG])
                ->assertRedirect('/anggota/simpanan/tarik')->assertSessionHasNoErrors();
        }

        PinjamanJenis::create([
            'kode' => 'toko', 'nama' => 'Toko', 'bunga_persen_per_bulan' => '2.0000',
            'plafon_maks' => 5000000, 'tenor_maks' => 12,
        ]);
        $this->post('/anggota/pinjaman/ajukan', [
            'loan_type' => 'toko', 'loan_total' => '100000', 'loan_term' => '4', 'payment_method' => 'potong_gaji',
        ])->assertRedirect('/anggota/pinjaman/riwayat')->assertSessionHasNoErrors();

        $events = Event::dispatched(AdminQueueCreated::class)->map(fn (array $arguments) => $arguments[0]);
        $this->assertSame([
            ['type' => 'orders', 'id' => Pesanan::sole()->id, 'label' => 'Pesanan baru'],
            ['type' => 'withdrawals', 'id' => PengajuanTarikSimpanan::sole()->id, 'label' => 'Pengajuan tarik baru'],
            ['type' => 'loans', 'id' => Pinjaman::sole()->id, 'label' => 'Pengajuan pinjaman baru'],
        ], $events->map(fn (AdminQueueCreated $event) => $event->broadcastWith())->all());
        foreach ($events as $event) {
            $this->assertInstanceOf(ShouldBroadcastNow::class, $event);
            $channels = is_array($event->broadcastOn()) ? $event->broadcastOn() : [$event->broadcastOn()];
            $this->assertContainsOnlyInstancesOf(PrivateChannel::class, $channels);
            $expected = ['private-admin.antrean'];
            if ($event->type === 'loans') {
                $expected[] = 'private-pinjaman.unit.'.Pinjaman::sole()->pinjaman_jenis_id;
            }
            $this->assertSame($expected, array_column($channels, 'name'));
            $this->assertSame('queue.created', $event->broadcastAs());
        }
    }

    public function test_broadcast_auth_signs_only_the_admin_channel_for_an_active_admin_session(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-app-key',
            'broadcasting.connections.reverb.secret' => 'test-app-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        require base_path('routes/channels.php');
        $payload = ['channel_name' => 'private-admin.antrean', 'socket_id' => '123.456'];

        $this->postJson('/broadcasting/auth', $payload)->assertUnauthorized();
        $this->member();
        $this->postJson('/broadcasting/auth', $payload)->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        $lastActivity = now()->subMinutes(20)->timestamp;
        $this->withSession(['auth_session_started_at' => $lastActivity, 'auth_last_activity_at' => $lastActivity])
            ->postJson('/broadcasting/auth', $payload)->assertOk()->assertJsonStructure(['auth'])
            ->assertSessionHas('auth_last_activity_at', $lastActivity);
        $this->postJson('/broadcasting/auth', ['channel_name' => 'private-unknown', 'socket_id' => '123.456'])->assertForbidden();
        $this->travel(40)->minutes();
        $this->postJson('/broadcasting/auth', $payload)->assertUnauthorized();
    }

    public function test_loan_channel_authorization_is_scoped_to_active_officer_and_unit(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-app-key',
            'broadcasting.connections.reverb.secret' => 'test-app-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        require base_path('routes/channels.php');
        $head = $this->loanUnitHead();
        $this->actingAs($head);
        $auth = fn (string $channel) => $this->postJson('/broadcasting/auth', [
            'channel_name' => 'private-'.$channel, 'socket_id' => '123.456',
        ]);
        $unitChannel = 'pinjaman.unit.'.$head->unit_pinjaman_id;
        $lastActivity = now()->subMinutes(5)->timestamp;
        $this->withSession(['auth_session_started_at' => $lastActivity, 'auth_last_activity_at' => $lastActivity]);
        $auth($unitChannel)->assertOk()->assertJsonStructure(['auth'])->assertSessionHas('auth_last_activity_at', $lastActivity);
        $auth('pinjaman.unit.'.($head->unit_pinjaman_id + 1))->assertForbidden();
        $auth('pinjaman.juru-bayar')->assertForbidden();
        $auth('admin.antrean')->assertForbidden();
        $head->forceFill(['loan_officer_disabled_at' => now()])->save();
        $auth($unitChannel)->assertRedirect('/login');
        $this->actingAs($this->loanOfficer('juru_bayar'));
        $auth('pinjaman.juru-bayar')->assertOk();
        $auth($unitChannel)->assertForbidden();
    }

    #[DataProvider('disabledBroadcastConnections')]
    public function test_checkout_still_persists_when_websockets_are_disabled(string $connection): void
    {
        config(['broadcasting.default' => $connection]);
        $this->member();
        $this->checkout();
        $this->assertDatabaseCount('pesanan_items', 1);
    }

    public static function disabledBroadcastConnections(): array
    {
        return [['null'], ['log']];
    }

    public function test_checkout_survives_an_unavailable_reverb_server(): void
    {
        $this->member();
        Exceptions::fake();
        $failure = new BroadcastException('Reverb unavailable');
        $attempt = [];
        $broadcaster = $this->mock(Broadcaster::class);
        $broadcaster->shouldReceive('broadcast')->once()
            ->andReturnUsing(function (array $channels, string $event, array $payload) use (&$attempt, $failure): never {
                unset($payload['socket']);
                $attempt = [array_map('strval', $channels), $event, $payload];

                throw $failure;
            });
        Broadcast::extend('unavailable', fn () => $broadcaster);
        config(['broadcasting.default' => 'unavailable', 'broadcasting.connections.unavailable.driver' => 'unavailable']);

        $this->checkout();
        $this->assertDatabaseCount('pesanan_items', 1);
        $this->assertSame([
            ['private-admin.antrean'], 'queue.created', ['type' => 'orders', 'id' => Pesanan::sole()->id, 'label' => 'Pesanan baru'],
        ], $attempt);
        Exceptions::assertReported(fn (BroadcastException $reported): bool => $reported === $failure);
    }

    public function test_admin_can_fall_back_to_polling_when_the_reverb_health_check_fails(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        config(['filament.broadcasting.echo' => ['key' => 'test-key']]);
        Http::fake(['http://127.0.0.1:8080/up' => Http::sequence()
            ->pushFailedConnection()->push(['health' => 'OK'])]);
        Http::preventStrayRequests();

        $this->getJson('/admin/antrean/sesi?probe=1')->assertNoContent()->assertHeader('X-Admin-Reverb-Ready', '0');
        $this->getJson('/admin/antrean/sesi?probe=1')->assertNoContent()->assertHeader('X-Admin-Reverb-Ready', '1');
    }

    public function test_passive_livewire_refresh_preserves_queue_state_without_extending_the_session(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
        foreach (['pesanan' => 'orders', 'pinjaman' => 'loans', 'pengajuan-tarik' => 'withdrawals'] as $path => $type) {
            $this->get('/admin/'.$path)->assertOk()
                ->assertSee('data-admin-queue-target="'.$type.'"', false)
                ->assertSee('id="admin-queue-config"', false);
        }
        $table = Livewire::test(ListPesanans::class)->set('activeTab', 'semua')->searchTable('uji')->call('setPage', 2);
        $table->call('refreshAdminQueue')->assertSet('activeTab', 'semua')
            ->assertSet('tableSearch', 'uji')->assertSet('paginators.page', 2);
        $dashboard = Livewire::test(AdminActions::class)->call('selectTab', 'orders')->assertSet('counts.orders', 0);
        Anggota::factory()->create()->pesanans()->create([
            'kode' => 'PESANAN-UJI', 'status' => 'baru', 'total' => 15000, 'tanggal' => now(),
        ]);
        $dashboard->call('refreshAdminQueue')->assertSet('counts.orders', 1)->assertSet('activeTab', 'orders');

        $this->freezeTime();
        $now = now()->timestamp;
        $lastActivity = $now - 120;
        $this->withSession(['auth_session_started_at' => $lastActivity, 'auth_last_activity_at' => $lastActivity]);
        $this->getJson('/admin/antrean/sesi')->assertNoContent()->assertSessionHas('auth_last_activity_at', $lastActivity);

        $snapshot = $dashboard->snapshot;
        $this->postJson(app(HandleRequests::class)->getUpdateUri(), ['components' => [[
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'refreshAdminQueue', 'params' => []]],
        ]]], ['X-Livewire' => 'true'])->assertOk()->assertSessionHas('auth_last_activity_at', $lastActivity);

        $this->postJson(app(HandleRequests::class)->getUpdateUri(), ['components' => [[
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'updates' => [],
            'calls' => [
                ['path' => '', 'method' => 'refreshAdminQueue', 'params' => []],
                ['path' => '', 'method' => 'selectTab', 'params' => ['loans']],
            ],
        ]]], ['X-Livewire' => 'true'])->assertOk()->assertSessionHas('auth_last_activity_at', $now);

        $this->travel(60)->minutes();
        $this->getJson('/admin/antrean/sesi')->assertUnauthorized();
        $this->assertGuest();
    }
}
