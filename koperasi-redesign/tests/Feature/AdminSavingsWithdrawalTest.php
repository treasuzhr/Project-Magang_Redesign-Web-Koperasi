<?php

namespace Tests\Feature;

use App\AdminSavings;
use App\AdminSavingsWithdrawal;
use App\Filament\Resources\PengajuanTariks\Pages\ListPengajuanTariks;
use App\Filament\Resources\PengajuanTariks\Pages\ViewPengajuanTarik;
use App\Filament\Resources\PengajuanTariks\PengajuanTarikResource;
use App\Filament\Resources\SimpananTransaksis\Pages\ListSimpananTransaksis;
use App\Models\Anggota;
use App\Models\PengajuanTarikSimpanan;
use App\Models\SimpananTransaksi;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminSavingsWithdrawalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $this->actingAs($admin);

        return $admin;
    }

    private function member(): Anggota
    {
        return Anggota::factory()->create([
            'user_id' => User::factory()->create(['must_change_password' => false])->id,
        ]);
    }

    private function deposit(Anggota $member, int $amount): SimpananTransaksi
    {
        return $member->simpananTransaksis()->create([
            'jenis' => 'sukarela',
            'tipe' => 'setor',
            'nominal' => $amount,
            'tanggal' => today()->toDateString(),
            'sumber' => 'manual',
        ]);
    }

    private function application(Anggota $member, int $amount): PengajuanTarikSimpanan
    {
        return $member->pengajuanTarikSimpanans()->create([
            'nominal' => $amount,
            'status' => 'menunggu',
            'tanggal_pengajuan' => today()->toDateString(),
            'request_token' => Str::random(40),
        ]);
    }

    private function assertInvalid(callable $action, string $field): void
    {
        try {
            $action();
            $this->fail('Transisi pengajuan tidak valid harus ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    public function test_withdrawal_toolbar_tabs_show_counts_and_filter_records(): void
    {
        $this->admin();
        $member = $this->member();
        $pending = $this->application($member, 5000);
        $approved = $this->application($member, 6000);
        $approved->update(['status' => 'disetujui']);

        $table = Livewire::test(ListPengajuanTariks::class)
            ->assertSet('activeTab', 'menunggu')
            ->assertSeeInOrder(['Menunggu', 'Disetujui', 'Ditolak', 'Semua'])
            ->assertSeeHtml('class="primkop-resource-tabs"')
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$approved]);
        $tabs = $table->instance()->getTabs();
        $this->assertSame([1, 1, 0, 2], array_values(array_map(fn ($tab): int => $tab->getBadge(), $tabs)));

        $table->set('activeTab', 'disetujui')->assertCanSeeTableRecords([$approved])->assertCanNotSeeTableRecords([$pending])
            ->set('activeTab', 'ditolak')->assertCountTableRecords(0)
            ->set('activeTab', 'semua')->assertCanSeeTableRecords([$pending, $approved]);
    }

    public function test_kanit_usipa_can_review_and_approve_withdrawal_and_ledger_is_debited_once(): void
    {
        $kanit = $this->loanUnitHead();
        $this->actingAs($kanit);
        $member = $this->member();
        $this->deposit($member, 250000);
        $application = $this->application($member, 80000);

        $this->assertSame('1', PengajuanTarikResource::getNavigationBadge());
        $this->get('/admin/pengajuan-tarik')->assertOk()->assertSee($member->nama);
        $this->get('/admin/pengajuan-tarik/'.$application->id)->assertOk()
            ->assertSee('Saldo sukarela saat ini')->assertSee('Rp 250.000');

        Livewire::test(ListPengajuanTariks::class)
            ->assertCanSeeTableRecords([$application])
            ->assertTableActionVisible('approve', $application)
            ->callTableAction('approve', $application, ['catatan_admin' => 'Saldo telah diperiksa.'])
            ->assertHasNoTableActionErrors();

        $application->refresh();
        $this->assertSame('disetujui', $application->status);
        $this->assertSame($kanit->id, $application->diproses_oleh);
        $this->assertNotNull($application->diproses_pada);
        $this->assertSame('Saldo telah diperiksa.', $application->catatan_admin);
        $this->assertSame(170000, $member->fresh()->saldoSimpanan('sukarela'));
        $this->assertSame(2, $member->simpananTransaksis()->count());
        $transaction = $application->transaksiSimpanan()->sole();
        $this->assertSame('tarik', $transaction->tipe);
        $this->assertSame('sukarela', $transaction->jenis);
        $this->assertSame(80000, $transaction->nominal);
        $this->assertSame('manual', $transaction->sumber);
    }

    public function test_approving_again_is_rejected_without_duplicate_ledger_transaction(): void
    {
        $this->actingAs($this->loanUnitHead());
        $member = $this->member();
        $this->deposit($member, 100000);
        $application = $this->application($member, 25000);
        $service = app(AdminSavingsWithdrawal::class);

        $service->approve($application);
        $this->assertInvalid(fn () => $service->approve($application), 'status');
        $this->assertSame(2, $member->simpananTransaksis()->count());
        $this->assertSame(1, SimpananTransaksi::query()->where('pengajuan_tarik_simpanan_id', $application->id)->count());
    }

    public function test_correcting_an_approved_withdrawal_restores_balance_without_reopening_the_application(): void
    {
        $admin = $this->admin();
        $member = $this->member();
        $this->deposit($member, 100000);
        $application = $this->application($member, 25000);
        $this->actingAs($this->loanUnitHead());
        app(AdminSavingsWithdrawal::class)->approve($application);
        $this->actingAs($admin);
        $withdrawal = $application->transaksiSimpanan()->sole();

        $this->assertSame(75000, $member->saldoSimpanan('sukarela'));

        Livewire::test(ListSimpananTransaksis::class)
            ->assertTableActionVisible('correct', $withdrawal)
            ->callTableAction('correct', $withdrawal, ['keterangan' => 'Koreksi transaksi tarik'])
            ->assertHasNoTableActionErrors()
            ->assertTableActionHidden('correct', $withdrawal);

        $reversal = $withdrawal->dikoreksiOleh()->sole();
        $this->assertSame('setor', $reversal->tipe);
        $this->assertSame('sukarela', $reversal->jenis);
        $this->assertSame(25000, $reversal->nominal);
        $this->assertSame($member->id, $reversal->anggota_id);
        $this->assertSame($withdrawal->tanggal->toDateString(), $reversal->tanggal->toDateString());
        $this->assertSame(100000, $member->saldoSimpanan('sukarela'));

        $this->assertInvalid(fn () => app(AdminSavings::class)->correct($withdrawal, 'Koreksi kedua'), 'keterangan');
        $this->assertSame(3, $member->simpananTransaksis()->count());
        $this->assertSame(100000, $member->saldoSimpanan('sukarela'));
        $this->assertSame('disetujui', $application->refresh()->status);
        $this->assertTrue($application->transaksiSimpanan()->sole()->is($withdrawal));
    }

    public function test_nabung_withdrawals_reserve_and_debit_only_nabung_balance(): void
    {
        $member = $this->member();
        $nabung = SimpananTransaksi::SUKARELA_NABUNG;
        $this->deposit($member, 200000);
        $this->deposit($member, 50000)->update(['jenis' => $nabung]);
        $this->actingAs($member->user);

        $path = '/anggota/simpanan/tarik';
        $form = $this->get($path)->assertOk()->assertSee('Sumber saldo')
            ->assertViewHas('withdrawalBalances', ['sukarela' => 200000, $nabung => 50000]);
        $payload = ['form_token' => $form->viewData('withdrawalToken'), 'jumlah' => '35.000', 'sumber_saldo' => $nabung];
        $this->post($path, array_replace($payload, ['sumber_saldo' => 'khusus']))->assertSessionHasErrors('sumber_saldo');
        $this->post($path, array_replace($payload, ['jumlah' => '60.000']))->assertSessionHasErrors('jumlah');
        $this->post($path, $payload)->assertRedirect($path)->assertSessionHasNoErrors();

        $application = $member->pengajuanTarikSimpanans()->sole();
        $this->assertSame($nabung, $application->jenis);
        $this->assertSame(50000, $member->saldoSimpanan($nabung));
        $history = $this->get($path)->assertOk()->assertViewHas('withdrawalBalances', ['sukarela' => 200000, $nabung => 15000]);
        $this->assertSame('Nabung', $history->viewData('rows')[0]['sumber_saldo']);

        $this->actingAs($this->loanUnitHead());
        app(AdminSavingsWithdrawal::class)->approve($application);
        $withdrawal = $application->transaksiSimpanan()->sole();
        $this->assertSame($nabung, $withdrawal->jenis);
        $this->assertSame('tarik', $withdrawal->tipe);
        $this->assertSame(15000, $member->saldoSimpanan($nabung));
        $this->assertSame(200000, $member->saldoSimpanan('sukarela'));

        $this->actingAs($member->user)->get('/anggota/simpanan/sukarela-nabung/'.today()->year)
            ->assertOk()->assertSeeText('Tarik')->assertSeeText('Rp -35.000');

        $this->admin();
        app(AdminSavings::class)->correct($withdrawal, 'Koreksi tarik Nabung');
        $this->assertSame(50000, $member->saldoSimpanan($nabung));
        $this->actingAs($member->user)->get($path)->assertOk()
            ->assertViewHas('withdrawalBalances', ['sukarela' => 200000, $nabung => 50000]);
    }

    public function test_approval_with_insufficient_current_balance_rolls_back_without_changes(): void
    {
        $this->actingAs($this->loanUnitHead());
        $member = $this->member();
        $this->deposit($member, 10000);
        $application = $this->application($member, 20000);

        try {
            app(AdminSavingsWithdrawal::class)->approve($application);
            $this->fail('Pengajuan melebihi saldo harus gagal.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Saldo sukarela saat ini Rp 10.000', $exception->errors()['status'][0]);
        }

        $this->assertSame('menunggu', $application->fresh()->status);
        $this->assertNull($application->fresh()->diproses_oleh);
        $this->assertSame(1, $member->simpananTransaksis()->count());
        $this->assertSame(10000, $member->fresh()->saldoSimpanan('sukarela'));
    }

    public function test_rejection_requires_a_note_and_releases_held_balance_without_ledger_change(): void
    {
        $this->actingAs($this->loanUnitHead());
        $member = $this->member();
        $this->deposit($member, 100000);
        $application = $this->application($member, 40000);
        $service = app(AdminSavingsWithdrawal::class);

        $this->assertInvalid(fn () => $service->reject($application, '   '), 'catatan_admin');
        $rejected = $service->reject($application, 'Data belum lengkap.');

        $this->assertSame('ditolak', $rejected->status);
        $this->assertSame('Data belum lengkap.', $rejected->catatan_admin);
        $this->assertNotNull($rejected->diproses_pada);
        $this->assertSame(1, $member->simpananTransaksis()->count());
        $this->assertSame(100000, $member->fresh()->saldoSimpanan('sukarela'));

        $this->actingAs($member->user)->get('/anggota/simpanan/tarik')->assertOk()
            ->assertSee('Ditolak')->assertSee('Alasan: Data belum lengkap.');
    }

    public function test_processed_application_cannot_be_rejected_or_approved_again(): void
    {
        $this->actingAs($this->loanUnitHead());
        $member = $this->member();
        $this->deposit($member, 100000);
        $application = $this->application($member, 20000);
        $service = app(AdminSavingsWithdrawal::class);

        $service->reject($application, 'Berkas tidak sesuai.');
        $this->assertInvalid(fn () => $service->approve($application), 'status');
        $this->assertInvalid(fn () => $service->reject($application, 'Coba lagi.'), 'status');
        $this->assertSame(1, $member->simpananTransaksis()->count());
        $this->assertSame('Berkas tidak sesuai.', $application->fresh()->catatan_admin);
    }

    public function test_admin_can_monitor_but_only_kanit_usipa_can_process_applications(): void
    {
        $member = $this->member();
        $this->deposit($member, 50000);
        $application = $this->application($member, 10000);

        $this->get('/admin/pengajuan-tarik')->assertRedirect('/login');
        $this->admin();
        $this->get('/admin/pengajuan-tarik')->assertOk()->assertSee($member->nama);
        Livewire::test(ListPengajuanTariks::class)->assertCanSeeTableRecords([$application])
            ->assertTableActionHidden('approve', $application)->assertTableActionHidden('reject', $application);
        $this->assertWithdrawalActionsForbidden($application);

        $this->actingAs($this->loanUnitHead('toko'))->get('/admin/pengajuan-tarik')->assertForbidden();
        $this->assertWithdrawalActionsForbidden($application);

        $this->actingAs($member->user)->get('/admin/pengajuan-tarik')->assertForbidden();
        $this->assertWithdrawalActionsForbidden($application);

        $staff = User::factory()->create(['role' => 'petugas', 'must_change_password' => false]);
        $this->actingAs($staff)->get('/admin/pengajuan-tarik')->assertForbidden();
        $this->assertWithdrawalActionsForbidden($application);
        $this->assertSame('menunggu', $application->refresh()->status);
        $this->assertNull($application->diproses_oleh);
    }

    private function assertWithdrawalActionsForbidden(PengajuanTarikSimpanan $application): void
    {
        foreach (['approve', 'reject'] as $decision) {
            try {
                app(AdminSavingsWithdrawal::class)->{$decision}($application, 'Tidak berwenang.');
                $this->fail('Pengguna tanpa izin tidak boleh memproses pengajuan.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
    }

    public function test_list_and_detail_are_read_only_for_admin_users(): void
    {
        $this->admin();
        $application = $this->application($this->member(), 1000);

        $this->assertFalse(PengajuanTarikResource::canCreate());
        $this->assertFalse(PengajuanTarikResource::canEdit($application));
        $this->assertFalse(PengajuanTarikResource::canDelete($application));
        Livewire::test(ViewPengajuanTarik::class, ['record' => (string) $application->id])
            ->assertActionHidden('approve')
            ->assertActionHidden('reject');

        $listUrl = PengajuanTarikResource::getUrl('index', ['activeTab' => 'menunggu', 'page' => 2]);
        $this->get(PengajuanTarikResource::getUrl('view', ['record' => $application]), ['Referer' => $listUrl])
            ->assertOk()->assertSeeText('Kembali')->assertSeeHtml('href="'.e($listUrl).'"');
    }
}
