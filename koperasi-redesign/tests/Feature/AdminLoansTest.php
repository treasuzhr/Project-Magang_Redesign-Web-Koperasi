<?php

namespace Tests\Feature;

use App\AdminLoans;
use App\Events\MemberDataChanged;
use App\Filament\Resources\Pinjamans\Pages\ListPinjamans;
use App\Filament\Resources\Pinjamans\Pages\ViewPinjaman;
use App\Filament\Resources\Pinjamans\PinjamanResource;
use App\Filament\Resources\Pinjamans\RelationManagers\AngsuransRelationManager;
use App\Http\Controllers\AuthController;
use App\LoanSimulator;
use App\MemberOverview;
use App\Models\Anggota;
use App\Models\PengajuanTarikSimpanan;
use App\Models\Pengurus;
use App\Models\Pinjaman;
use App\Models\PinjamanJenis;
use App\Models\ShuPeriode;
use App\Models\SimpananTransaksi;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use ZipArchive;

class AdminLoansTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    private function admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
    }

    private function loan(string $code = 'usipa'): Pinjaman
    {
        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['must_change_password' => false])->id]);
        $kind = PinjamanJenis::firstOrCreate(['kode' => $code], ['nama' => $code === 'usipa' ? 'Unit Simpan Pinjam' : $code, 'bunga_persen_per_bulan' => 1, 'plafon_maks' => 50000000, 'tenor_maks' => 36, 'butuh_dokumen_akad' => $code === PinjamanJenis::USP_KHUSUS]);

        return $member->pinjamans()->create(['pinjaman_jenis_id' => $kind->id, 'kode' => fake()->unique()->numerify('ADM-########'), 'jumlah' => 1000001, 'tenor_bulan' => 3, 'bunga_persen_per_bulan' => '1.0000', 'metode_bayar' => 'potong_gaji', 'status' => 'diajukan', 'tanggal_pengajuan' => '2026-01-01']);
    }

    private function assertInvalid(callable $action, string $field): void
    {
        try {
            $action();
            $this->fail('Transisi tidak valid harus ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    public function test_admin_can_replace_the_word_akad_template_downloaded_by_members(): void
    {
        Storage::fake('local');
        $this->admin();
        $queue = Livewire::test(ListPinjamans::class)->assertActionVisible('akadTemplate');

        foreach (['Versi pertama', 'Versi pengganti'] as $revision) {
            $path = tempnam(sys_get_temp_dir(), 'akad-test-');
            try {
                $zip = new ZipArchive;
                $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
                $zip->addFromString('[Content_Types].xml', '<Types/>');
                $zip->addFromString('word/document.xml', '<document>'.$revision.'</document>');
                $zip->close();
                $contents = file_get_contents($path);
            } finally {
                unlink($path);
            }

            $file = UploadedFile::fake()->createWithContent('akad.docx', $contents)
                ->mimeType('application/vnd.openxmlformats-officedocument.wordprocessingml.document');
            $queue->callAction('akadTemplate', data: ['template' => $file])->assertHasNoActionErrors();
            $this->assertSame($contents, Storage::disk('local')->get('templates/akad-murabahah.docx'));
        }

        $queue->callAction('akadTemplate', data: ['template' => UploadedFile::fake()->create('rusak.docx', mimeType: 'application/zip')])
            ->assertHasActionErrors(['template']);
        $this->assertSame(['templates/akad-murabahah.docx'], Storage::disk('local')->allFiles('templates'));
        $bytes = Storage::disk('local')->get('templates/akad-murabahah.docx');
        $this->assertSame($contents, $bytes);

        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['must_change_password' => false])->id]);
        $download = $this->actingAs($member->user)->get(route('anggota.pinjaman.akad-template'));
        $download->assertDownload('template-akad-murabahah.docx');
        $this->assertSame($bytes, $download->baseResponse->getFile()->getContent());
        $this->get(PinjamanResource::getUrl('index'))->assertForbidden();
    }

    public function test_loan_date_range_filters_submissions_inside_the_active_tab(): void
    {
        $this->admin();
        $inside = $this->loan();
        $outside = $this->loan();
        $outside->update(['tanggal_pengajuan' => '2026-01-02']);
        $approved = $this->approveLoan($this->loan());

        $queue = Livewire::test(ListPinjamans::class)
            ->filterTable('tanggal_pengajuan', ['dari' => '2026-01-01', 'sampai' => '2026-01-01'])
            ->assertCanSeeTableRecords([$inside])
            ->assertCanNotSeeTableRecords([$outside, $approved])
            ->set('activeTab', 'disetujui')
            ->assertCanSeeTableRecords([$approved])
            ->assertCanNotSeeTableRecords([$inside, $outside]);
        $this->assertNull($queue->instance()->getTable()->getFilter('status'));
        $this->assertNotNull($queue->instance()->getTable()->getFilter('pinjaman_jenis_id'));
    }

    public function test_loan_table_can_hide_a_default_column_show_an_optional_column_and_reset(): void
    {
        $this->admin();
        $loan = $this->loan();
        $table = Livewire::test(ListPinjamans::class)->assertTableActionVisible('view', $loan);
        $columns = $table->get('tableColumns');
        foreach ($columns as &$column) {
            $this->assertTrue($column['isToggleable']);
            if ($column['name'] === 'tenor_bulan') {
                $column['isToggled'] = false;
            }
            if ($column['name'] === 'metode_bayar') {
                $column['isToggled'] = true;
            }
        }
        unset($column);

        $table->call('applyTableColumnManager', $columns)->assertTableActionVisible('view', $loan);
        $visible = $table->instance()->getTable()->getVisibleColumns();
        $this->assertArrayNotHasKey('tenor_bulan', $visible);
        $this->assertArrayHasKey('metode_bayar', $visible);

        // Reopen the table with its saved column choices, then uncheck a previously enabled column.
        $table = Livewire::test(ListPinjamans::class);
        $columns = $table->get('tableColumns');
        $paymentIndex = array_search('metode_bayar', array_column($columns, 'name'), true);
        $this->assertNotFalse($paymentIndex);
        $this->assertTrue($columns[$paymentIndex]['isToggled']);
        $this->assertTrue($columns[$paymentIndex]['isToggleable']);
        $columns[$paymentIndex]['isToggled'] = false;
        $table->call('applyTableColumnManager', $columns)->assertTableActionVisible('view', $loan);
        $this->assertArrayNotHasKey('metode_bayar', $table->instance()->getTable()->getVisibleColumns());

        $table->call('resetTableColumnManager')->assertTableActionVisible('view', $loan);
        $visible = $table->instance()->getTable()->getVisibleColumns();
        $this->assertArrayHasKey('tenor_bulan', $visible);
        $this->assertArrayNotHasKey('metode_bayar', $visible);
    }

    public function test_panel_approval_and_disbursement_create_exact_flat_schedule_and_update_member_pages(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-31'));
        $this->admin();
        $loan = $this->loan();
        $this->actingAs($this->loanOfficer('juru_bayar'));
        Livewire::test(ListPinjamans::class)->searchTable($loan->anggota->user->nip)
            ->assertCanSeeTableRecords([$loan])->callTableAction('verify', $loan)->assertHasNoTableActionErrors();
        $this->assertSame('diajukan', $loan->fresh()->status);
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));
        Livewire::test(ListPinjamans::class)->callTableAction('approve', $loan)->assertHasNoTableActionErrors();
        $this->assertSame('disetujui', $loan->fresh()->status);
        $this->assertSame('2026-01-31', $loan->fresh()->tanggal_disetujui->toDateString());
        $this->assertSame(0, $loan->angsurans()->count());
        $this->travelTo(CarbonImmutable::parse('2026-02-04'));
        $relation = Livewire::test(AngsuransRelationManager::class, ['ownerRecord' => $loan->fresh(), 'pageClass' => ViewPinjaman::class])->assertCountTableRecords(0);
        Livewire::test(ViewPinjaman::class, ['record' => (string) $loan->id])
            ->callAction(TestAction::make('disburse')->schemaComponent('payrollReview', 'content'), data: ['tanggal_pencairan' => '2026-01-31'])
            ->assertHasNoActionErrors()->assertDispatched('loan-updated');
        $loan->refresh();
        $this->assertSame('berjalan', $loan->status);
        $this->assertSame('2026-01-31', $loan->tanggal_pencairan->toDateString());
        $rows = $loan->angsurans()->orderBy('angsuran_ke')->get();
        $this->assertCount(3, $rows);
        $relation->dispatch('loan-updated')->assertCanSeeTableRecords($rows)->assertTableActionHidden('markPaid', $rows->first())
            ->assertTableBulkActionHidden('markPaid');
        $this->assertSame([333333, 333333, 333335], $rows->pluck('pokok')->all());
        $this->assertSame(1000001, $rows->sum('pokok'));
        $this->assertSame([10000, 10000, 10000], $rows->pluck('bunga')->all());
        $this->assertSame(['2026-02-28', '2026-03-31', '2026-04-30'], $rows->map(fn ($row): string => $row->jatuh_tempo->toDateString())->all());
        $this->assertSame(['belum'], $rows->pluck('status')->unique()->values()->all());
        $this->assertFalse(PinjamanResource::canEdit($loan));
        $this->assertFalse(PinjamanResource::canCreate());
        $this->actingAs($loan->anggota->user)->get('/anggota/pinjaman/'.$loan->id)->assertOk()->assertSee('Unit Simpan Pinjam');
        $this->assertSame([1000001, 1000001, 0], array_column($this->get('/anggota')->assertOk()->viewData('stats')['pinjaman'], 'amount'));
        $this->travelBack();
    }

    public function test_shop_unit_head_can_approve_and_record_disbursement_from_the_loan_queue(): void
    {
        $this->admin();
        $loan = $this->loan('toko');
        Event::fake([MemberDataChanged::class]);

        $this->actingAs($this->loanOfficer('juru_bayar'));
        app(AdminLoans::class)->verify($loan);
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));
        Livewire::test(ListPinjamans::class)
            ->callTableAction('approve', $loan)
            ->assertNotified('Pengajuan disetujui.');
        $queue = Livewire::test(ListPinjamans::class)->set('activeTab', 'disetujui');

        $this->assertSame('disetujui', $loan->refresh()->status);
        $queue->assertTableActionVisible('disburse', $loan)
            ->mountTableAction('disburse', $loan)
            ->assertActionMounted(TestAction::make('disburse')->table($loan));
        $this->assertSame('disetujui', $loan->refresh()->status);

        $queue->call('callMountedAction')
            ->assertNotified('Pencairan dicatat dan jadwal angsuran dibuat.')
            ->set('activeTab', 'berjalan')
            ->assertCanSeeTableRecords([$loan]);

        $this->assertSame('berjalan', $loan->refresh()->status);
        $this->assertSame(today()->toDateString(), $loan->tanggal_pencairan->toDateString());
        $this->assertSame(3, $loan->angsurans()->count());
        Event::assertDispatched(MemberDataChanged::class, fn (MemberDataChanged $event): bool => $event->id === $loan->id && $event->type === 'loan.berjalan'
            && $event->broadcastOn()->name === 'private-anggota.'.$loan->anggota_id);
    }

    public function test_disbursement_is_denied_to_other_roles_wrong_units_and_disabled_unit_heads(): void
    {
        $this->admin();
        $admin = auth()->user();
        $loan = $this->approveLoan($this->loan(PinjamanJenis::USP_KHUSUS));
        $shopLoan = $this->loan('toko');
        $disabled = $this->loanOfficer('kepala_unit', $loan->jenis);
        $disabled->forceFill(['loan_officer_disabled_at' => now()])->save();

        Livewire::test(ListPinjamans::class)->set('activeTab', 'disetujui')
            ->assertCanSeeTableRecords([$loan])->assertTableActionHidden('disburse', $loan);
        Livewire::test(ViewPinjaman::class, ['record' => $loan->getRouteKey()])->assertActionHidden('disburse');

        Event::fake([MemberDataChanged::class]);
        foreach ([$admin, $this->loanOfficer('juru_bayar'), $this->loanOfficer('ketua_primkop'),
            $this->loanOfficer('kepala_unit', $shopLoan->jenis), $disabled, $loan->anggota->user] as $actor) {
            $this->actingAs($actor);
            try {
                app(AdminLoans::class)->disburse($loan);
                $this->fail('Akun tanpa izin tidak boleh mencatat pencairan.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }

        $this->assertSame('disetujui', $loan->refresh()->status);
        $this->assertNull($loan->tanggal_pencairan);
        $this->assertSame(0, $loan->angsurans()->count());
        Event::assertNotDispatched(MemberDataChanged::class);
    }

    public function test_disbursement_validation_is_visible_when_the_queue_cannot_disburse_a_loan(): void
    {
        $this->admin();
        $loan = $this->approveLoan($this->loan());
        $schedule = app(LoanSimulator::class)->schedule($loan->jumlah, $loan->tenor_bulan, $loan->bunga_persen_per_bulan, CarbonImmutable::today());
        $loan->angsurans()->create($schedule[0]);

        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));
        Livewire::test(ListPinjamans::class)->set('activeTab', 'disetujui')
            ->callTableAction('disburse', $loan)
            ->assertNotified('Pencairan belum dapat dicatat');

        $this->assertSame('disetujui', $loan->refresh()->status);
        $this->assertNull($loan->tanggal_pencairan);
        $this->assertSame(1, $loan->angsurans()->count());
    }

    public function test_disbursement_date_cannot_be_before_approval_or_in_the_future(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-31'));
        $this->admin();
        $loan = $this->approveLoan($this->loan());
        $service = app(AdminLoans::class);
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));

        $this->assertInvalid(fn () => $service->disburse($loan, '2026-01-30'), 'tanggal_pencairan');
        $this->assertInvalid(fn () => $service->disburse($loan, '2026-02-01'), 'tanggal_pencairan');
        $this->assertSame('disetujui', $loan->refresh()->status);
        $this->assertNull($loan->tanggal_pencairan);
        $this->assertSame(0, $loan->angsurans()->count());
    }

    public function test_invalid_transitions_required_rejection_note_and_duplicate_schedule_are_rejected(): void
    {
        $this->admin();
        $loan = $this->loan();
        $service = app(AdminLoans::class);
        $admin = auth()->user();
        $unitHead = $this->loanOfficer('kepala_unit', $loan->jenis);
        $this->actingAs($unitHead);
        $this->assertInvalid(fn () => $service->disburse($loan), 'status');
        $payrollOfficer = $this->loanOfficer('juru_bayar');
        $this->actingAs($payrollOfficer);
        $this->assertInvalid(fn () => $service->reject($loan, '  '), 'catatan_admin');
        $this->actingAs($admin);
        $this->approveLoan($loan);
        $this->actingAs($unitHead);
        $this->assertInvalid(fn () => $service->approve($loan), 'status');
        $this->assertInvalid(fn () => $service->reject($loan, 'Terlambat'), 'status');
        $service->disburse($loan);
        $before = $loan->angsurans()->get()->toArray();
        $this->assertInvalid(fn () => $service->disburse($loan), 'status');
        $this->assertSame($before, $loan->angsurans()->get()->toArray());
        $rejected = $this->loan();
        $this->actingAs($payrollOfficer);
        Livewire::test(ListPinjamans::class)->callTableAction('reject', $rejected, ['catatan_admin' => 'Dokumen belum lengkap'])->assertHasNoTableActionErrors();
        $this->assertSame('ditolak', $rejected->fresh()->status);
        $this->assertSame('Dokumen belum lengkap', $rejected->fresh()->catatan_admin);
        $this->assertSame($payrollOfficer->id, $rejected->fresh()->ditolak_oleh);
        $this->actingAs($this->loanOfficer('kepala_unit', $rejected->jenis));
        $this->assertInvalid(fn () => $service->approve($rejected), 'status');
        $this->assertSame(0, $rejected->angsurans()->count());
    }

    public function test_admin_cannot_reject_a_pending_loan(): void
    {
        $this->admin();
        $loan = $this->loan();

        Livewire::test(ListPinjamans::class)->assertTableActionHidden('reject', $loan);
        Livewire::test(ViewPinjaman::class, ['record' => $loan->getRouteKey()])->assertActionHidden('reject');

        try {
            app(AdminLoans::class)->reject($loan, 'Catatan dari admin');
            $this->fail('Admin tidak boleh menolak pengajuan.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertSame('diajukan', $loan->refresh()->status);
        $this->assertNull($loan->ditolak_oleh);
    }

    public function test_single_and_bulk_payments_close_the_loan_and_reject_foreign_or_paid_installments(): void
    {
        $this->admin();
        $admin = auth()->user();
        $payrollOfficer = $this->loanOfficer('juru_bayar');
        $loan = $this->loan();
        $service = app(AdminLoans::class);
        $this->approveLoan($loan);
        $unitHead = $this->loanOfficer('kepala_unit', $loan->jenis);
        $this->actingAs($unitHead);
        $service->disburse($loan);
        $first = $loan->angsurans()->firstOrFail();
        $this->actingAs($admin);
        try {
            $service->markPaid($loan, [$first->id], today()->toDateString());
            $this->fail('Admin tidak boleh mencatat angsuran bulanan.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame('belum', $first->fresh()->status);

        $this->actingAs($payrollOfficer);
        Livewire::test(AngsuransRelationManager::class, ['ownerRecord' => $loan, 'pageClass' => ViewPinjaman::class])
            ->callTableAction('markPaid', $first, ['tanggal_bayar' => today()->toDateString()])->assertHasNoTableActionErrors();
        $this->assertSame('lunas', $first->fresh()->status);
        $this->assertSame(today()->toDateString(), $first->fresh()->tanggal_bayar->toDateString());
        $this->assertSame('berjalan', $loan->fresh()->status);
        $this->assertInvalid(fn () => $service->markPaid($loan, [$first->id], today()->toDateString()), 'ids');
        $other = $this->loan();
        $this->actingAs($admin);
        $this->approveLoan($other);
        $this->actingAs($unitHead);
        $service->disburse($other);
        $this->actingAs($payrollOfficer);
        $this->assertInvalid(fn () => $service->markPaid($loan, [$other->angsurans()->firstOrFail()->id], today()->toDateString()), 'ids');
        $remaining = $loan->angsurans()->where('status', '!=', 'lunas')->get();
        Livewire::test(AngsuransRelationManager::class, ['ownerRecord' => $loan->fresh(), 'pageClass' => ViewPinjaman::class])
            ->callTableBulkAction('markPaid', $remaining, ['tanggal_bayar' => today()->toDateString()])->assertHasNoTableBulkActionErrors();
        $this->assertSame('lunas', $loan->fresh()->status);
        $this->assertSame(3, $loan->angsurans()->where('status', 'lunas')->count());
        $this->assertSame(0, app(MemberOverview::class)->loanSummary($loan->anggota)['active_remaining']);
        $this->actingAs($loan->anggota->user)->get('/anggota/pinjaman/'.$loan->id)->assertOk()->assertSee('Lunas');
        $this->assertSame([0, 1000001, 0], array_column($this->get('/anggota')->assertOk()->viewData('stats')['pinjaman'], 'amount'));
    }

    public function test_schedule_failure_rolls_back_every_row_and_status(): void
    {
        $this->admin();
        $loan = $this->loan();
        $this->approveLoan($loan);
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));
        $rows = (new LoanSimulator)->schedule($loan->jumlah, $loan->tenor_bulan, $loan->bunga_persen_per_bulan, CarbonImmutable::today());
        $this->mock(LoanSimulator::class)->shouldReceive('schedule')->once()->andReturn([$rows[0], $rows[0]]);
        try {
            app(AdminLoans::class)->disburse($loan);
            $this->fail('Jadwal duplikat harus gagal.');
        } catch (QueryException) {
            $this->assertSame(0, $loan->angsurans()->count());
            $this->assertSame('disetujui', $loan->fresh()->status);
        }
        $small = (new LoanSimulator)->schedule(2, 5, '1.0000', CarbonImmutable::today());
        $this->assertSame([0, 0, 0, 0, 2], array_column($small, 'pokok'));
    }

    public function test_admin_only_pages_actions_and_private_akad_download(): void
    {
        Storage::fake('local');
        $loan = $this->loan();
        $loan->update(['dokumen_akad_path' => 'akad/loan.pdf']);
        Storage::disk('local')->put('akad/loan.pdf', 'private-test');
        $this->get('/admin/pinjaman')->assertRedirect('/login');
        $this->admin();
        $this->get('/admin/pinjaman')->assertOk();
        $this->get('/admin/pinjaman/'.$loan->id)->assertOk();
        $this->get(route('admin.pinjaman.akad', $loan))->assertDownload('loan.pdf');
        $loan->update(['dokumen_akad_path' => '../secret.pdf']);
        $this->get(route('admin.pinjaman.akad', $loan))->assertNotFound();
        $this->actingAs($loan->anggota->user);
        foreach (['/admin/pinjaman', '/admin/pinjaman/'.$loan->id, route('admin.pinjaman.akad', $loan)] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->expectException(HttpException::class);
        app(AdminLoans::class)->approve($loan);
    }

    public function test_special_loan_requires_all_three_reviewers_and_keeps_other_units_out(): void
    {
        $this->withoutVite();
        $this->admin();
        $ordinary = $this->loan();
        $special = $this->loan(PinjamanJenis::USP_KHUSUS);
        $service = app(AdminLoans::class);
        Event::fake([MemberDataChanged::class]);

        Livewire::test(ListPinjamans::class)->assertTableActionHidden('approve', $special);
        $payer = $this->loanOfficer('juru_bayar');
        $wrongHead = $this->loanOfficer('kepala_unit', $ordinary->jenis);
        $rightHead = $this->loanOfficer('kepala_unit', $special->jenis);
        $chair = $this->loanOfficer('ketua_primkop');

        $this->actingAs($chair);
        $this->assertInvalid(fn () => $service->approve($special), 'status');
        Livewire::test(ListPinjamans::class)->assertSet('activeTab', 'menunggu_ketua')
            ->assertCanNotSeeTableRecords([$ordinary, $special])
            ->set('activeTab', 'semua')->assertCanSeeTableRecords([$special])->assertCanNotSeeTableRecords([$ordinary]);

        $this->actingAs($payer);
        $this->get('/admin/pinjaman')->assertOk();
        $this->get('/admin/anggota')->assertForbidden();
        $this->get('/admin')->assertForbidden();
        Livewire::test(ListPinjamans::class)->assertCanSeeTableRecords([$ordinary, $special])
            ->callTableAction('verify', $special)->assertHasNoTableActionErrors();
        $this->assertSame($payer->id, $special->refresh()->diperiksa_oleh);
        $this->assertInvalid(fn () => $service->verify($special), 'status');

        $this->actingAs($wrongHead);
        $this->get('/admin/pinjaman/'.$special->id)->assertNotFound();
        $this->get(route('admin.pinjaman.akad', $special))->assertForbidden();
        try {
            $service->approve($special);
            $this->fail('Kepala Unit lain tidak boleh menyetujui pengajuan.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->actingAs($rightHead);
        $this->get('/admin/pinjaman')->assertOk()->assertSee('Primkop Kanit USP Khusus');
        Livewire::test(ViewPinjaman::class, ['record' => $special->getRouteKey()])
            ->callAction(TestAction::make('approve')->schemaComponent('payrollReview', 'content'))
            ->assertHasNoActionErrors();
        $this->assertSame('diajukan', $special->refresh()->status);
        $this->assertSame($rightHead->id, $special->disetujui_unit_oleh);
        Livewire::test(ListPinjamans::class)->assertTableActionHidden('disburse', $special);
        $this->assertInvalid(fn () => $service->disburse($special), 'status');
        Event::assertNotDispatched(MemberDataChanged::class);

        $this->flushSession()->actingAs($chair);
        Livewire::test(ListPinjamans::class)->assertCanSeeTableRecords([$special])->assertCanNotSeeTableRecords([$ordinary]);
        Livewire::test(ViewPinjaman::class, ['record' => $special->getRouteKey()])
            ->callAction(TestAction::make('approve')->schemaComponent('payrollReview', 'content'))
            ->assertHasNoActionErrors();
        $this->assertSame('disetujui', $special->refresh()->status);
        $this->assertSame($chair->id, $special->disetujui_ketua_oleh);
        Event::assertDispatched(MemberDataChanged::class, fn (MemberDataChanged $event): bool => $event->type === 'loan.disetujui' && $event->id === $special->id);

        $this->flushSession()->actingAs($rightHead);
        Livewire::test(ListPinjamans::class)->set('activeTab', 'disetujui')->assertTableActionVisible('disburse', $special)
            ->callTableAction('disburse', $special)->assertNotified('Pencairan dicatat dan jadwal angsuran dibuat.');
        $this->assertSame('berjalan', $special->refresh()->status);
    }

    public function test_chair_monitoring_shows_aggregate_data_and_is_scoped_to_the_chair(): void
    {
        $loan = $this->loan();
        $loan->anggota->update(['nama' => 'Nama anggota yang tidak perlu ditampilkan']);
        $loan->anggota->simpananTransaksis()->create([
            'jenis' => 'wajib', 'tipe' => 'setor', 'nominal' => 240000, 'tanggal' => today(), 'sumber' => 'manual',
        ]);
        $loan->anggota->simpananTransaksis()->create([
            'jenis' => SimpananTransaksi::SUKARELA_NABUNG, 'tipe' => 'setor', 'nominal' => 90000, 'tanggal' => today(), 'sumber' => 'manual',
        ]);
        PengajuanTarikSimpanan::create([
            'anggota_id' => $loan->anggota_id, 'nominal' => 17500, 'status' => 'menunggu', 'tanggal_pengajuan' => today(),
            'request_token' => 'monitoring-ketua-tarik-uji',
        ]);
        ShuPeriode::create(['tahun' => 2026, 'status' => 'draft', 'shu_bersih' => 350000]);
        $head = Pengurus::create(['nama' => 'Pengurus Uji', 'jabatan' => 'Ketua', 'periode' => '2026', 'kelompok' => 'Pengurus', 'aktif' => true]);
        Pengurus::create(['nama' => 'Pengurus Pendamping', 'jabatan' => 'Sekretaris', 'periode' => '2026', 'kelompok' => 'Pengurus', 'aktif' => true, 'atasan_id' => $head->id]);
        $chair = $this->loanOfficer('ketua_primkop');
        $url = route('filament.admin.pages.monitoring-ketua');

        $this->assertSame('filament.admin.pages.monitoring-ketua', AuthController::dashboardRoute($chair));
        $this->actingAs($chair)->get($url)->assertOk()->assertSeeInOrder([
            'Saldo simpanan', 'Rp 240.000', 'Nabung', 'Rp 90.000',
            'Pengajuan tarik simpanan', 'Rp 17.500', 'Pinjaman lintas unit', 'Unit Simpan Pinjam',
            'SHU per periode', 'Rp 350.000', 'Keanggotaan', 'Struktur pengurus', 'Melapor kepada Pengurus Uji',
        ])->assertSee('Persetujuan USIPA Khusus')->assertDontSee($loan->anggota->nama)->assertDontSee($loan->kode);
        $this->get('/admin/anggota')->assertForbidden();
        $this->get('/admin/shu')->assertForbidden();

        $this->actingAs($this->loanUnitHead())->get($url)->assertForbidden();
        $this->actingAs($this->loanOfficer('juru_bayar'))->get($url)->assertForbidden();
    }

    public function test_kanit_and_chair_use_the_shared_officer_layout_on_loans_and_account_pages(): void
    {
        $shop = $this->loan('toko');
        $regular = $this->loan();
        $special = $this->loan(PinjamanJenis::USP_KHUSUS);

        foreach ([
            [$this->loanOfficer('kepala_unit', $shop->jenis), $shop, 'Primkop Kanit Toko'],
            [$this->loanOfficer('kepala_unit', $regular->jenis), $regular, 'Primkop Kanit USP'],
            [$this->loanOfficer('kepala_unit', $special->jenis), $special, 'Primkop Kanit USP Khusus'],
            [$this->loanOfficer('ketua_primkop'), $special, 'Ketua Primkop'],
        ] as [$officer, $loan, $brand]) {
            $this->flushSession()->actingAs($officer);

            foreach ([
                '/admin/pinjaman' => 'primkop-payroll-page-hero',
                '/admin/pinjaman/'.$loan->id => 'primkop-payroll-loan-header',
                '/admin/akun-saya' => 'primkop-payroll-page-hero',
            ] as $url => $headerClass) {
                $this->get($url)->assertOk()
                    ->assertSeeHtml('class="primkop-payroll-nav" aria-label="'.$brand.'"')
                    ->assertSeeHtml('class="'.$headerClass.'"')
                    ->assertDontSee('fi-global-search-ctn')
                    ->assertDontSee('Buka atau tutup sidebar');
            }
        }
    }

    public function test_payroll_officer_can_log_in_and_record_a_confirmed_installment(): void
    {
        $this->admin();
        $this->get('/admin/pinjaman')->assertOk()
            ->assertDontSeeHtml('class="primkop-payroll-nav"')
            ->assertDontSee('fi-global-search-ctn', false)
            ->assertSee('fi-ta-search-field', false)
            ->assertSee('fi-layout-sidebar-toggle-btn', false);
        $loan = $this->approveLoan($this->loan());
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));
        app(AdminLoans::class)->disburse($loan);
        $payer = $this->loanOfficer('juru_bayar');
        auth()->logout();

        $this->withSession(['captcha_answer' => 'ABC123', 'captcha_answer_created_at' => now()->timestamp])
            ->post('/login', ['member_id' => $payer->nip, 'password' => 'password', 'captcha' => 'ABC123'])
            ->assertRedirect('/admin/pinjaman');
        $this->assertAuthenticatedAs($payer);
        $pending = $this->loan();
        $reviewed = app(AdminLoans::class)->verify($this->loan());
        $this->get('/admin/pinjaman')->assertOk()
            ->assertSeeHtml('class="primkop-payroll-nav" aria-label="Primkop Juru Bayar"')->assertSee('Daftar')
            ->assertDontSee('fi-global-search-ctn')->assertSee('fi-ta-search-field')
            ->assertDontSee('Buka atau tutup sidebar')
            ->assertSee('Primkop Juru Bayar')->assertDontSee('Primkop Admin')
            ->assertDontSee('Periksa pengajuan')->assertDontSee('Catat angsuran')->assertDontSee('Semua pinjaman')
            ->assertSee('Perlu diperiksa')->assertSee('Berjalan')->assertSee('Semua')
            ->assertSee('Akun saya')->assertSeeHtml('href="'.route('filament.admin.pages.akun-saya').'"');
        $this->get('/admin/akun-saya')->assertOk()
            ->assertSeeHtml('class="primkop-payroll-nav" aria-label="Primkop Juru Bayar"')
            ->assertSee('Konfirmasi password baru');
        $this->get('/admin/pinjaman/'.$pending->id)->assertOk()
            ->assertSeeHtml('class="primkop-payroll-loan-header"')
            ->assertSee('Ringkasan pinjaman')
            ->assertSee('Tenor')
            ->assertSee('3 bulan')
            ->assertSee('Menunggu Juru Bayar')
            ->assertSee('Pemeriksaan pengajuan')
            ->assertSee('Selesai diperiksa')
            ->assertSee('Kembali');
        Livewire::test(ListPinjamans::class)->assertSet('activeTab', 'perlu_diperiksa')
            ->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$loan, $reviewed])
            ->set('activeTab', 'berjalan')->assertCanSeeTableRecords([$loan])->assertCanNotSeeTableRecords([$pending])
            ->set('activeTab', 'semua')->searchTable($pending->kode)
            ->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$loan, $reviewed]);
        Livewire::test(ViewPinjaman::class, ['record' => $pending->getRouteKey()])
            ->callAction(TestAction::make('verify')->schemaComponent('payrollReview', 'content'))
            ->assertHasNoActionErrors()
            ->assertSee('Menunggu Kepala Unit')
            ->assertDontSee('Pemeriksaan pengajuan');
        $first = $loan->angsurans()->orderBy('angsuran_ke')->firstOrFail();
        Livewire::test(AngsuransRelationManager::class, ['ownerRecord' => $loan, 'pageClass' => ViewPinjaman::class])
            ->callTableAction('markPaid', $first, ['tanggal_bayar' => today()->toDateString()])
            ->assertHasNoTableActionErrors();

        $this->assertSame($payer->id, $first->refresh()->dicatat_oleh);
        $this->assertSame('lunas', $first->status);
        $this->assertSame(666668, app(MemberOverview::class)->loanSummary($loan->anggota)['active_remaining']);
    }
}
