<?php

namespace Tests\Feature;

use App\AdminLoans;
use App\Events\MemberDataChanged;
use App\Filament\Pages\Dashboard;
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
use PHPUnit\Framework\Attributes\TestWith;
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
        $kind = PinjamanJenis::firstOrCreate(['kode' => $code], ['nama' => $code === 'usipa' ? 'USIPA' : $code, 'bunga_persen_per_bulan' => 1, 'plafon_maks' => 50000000, 'tenor_maks' => 36, 'butuh_dokumen_akad' => $code === PinjamanJenis::USP_KHUSUS]);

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
            ->assertCanSeeTableRecords([$inside, $approved])
            ->assertCanNotSeeTableRecords([$outside])
            ->filterTable('status', 'kepala_unit')
            ->assertCanSeeTableRecords([$inside])
            ->assertCanNotSeeTableRecords([$outside, $approved])
            ->filterTable('status', 'disetujui')
            ->assertCanSeeTableRecords([$approved])
            ->assertCanNotSeeTableRecords([$inside, $outside]);
        $this->assertNotNull($queue->instance()->getTable()->getFilter('status'));
        $this->assertNotNull($queue->instance()->getTable()->getFilter('pinjaman_jenis_id'));
    }

    public function test_loan_tabs_and_status_filters_keep_pending_stages_and_unit_permissions(): void
    {
        $this->admin();
        $documents = $this->loan();
        $salary = $this->loan();
        $chair = $this->loan(PinjamanJenis::USP_KHUSUS);
        $disbursement = $this->approveLoan($this->loan());
        $rejection = $this->loan();
        $rejected = $this->loan();
        $rejected->update(['status' => 'ditolak']);
        $outside = $this->loan('toko');

        $head = $this->loanOfficer('kepala_unit', $documents->jenis);
        $this->actingAs($head);
        app(AdminLoans::class)->checkDocuments($salary);
        app(AdminLoans::class)->checkDocuments($rejection);
        $this->actingAs($this->loanOfficer('kepala_unit', $chair->jenis));
        app(AdminLoans::class)->checkDocuments($chair);
        $payer = $this->loanOfficer('juru_bayar');
        $this->actingAs($payer);
        app(AdminLoans::class)->verify($chair);
        app(AdminLoans::class)->reject($rejection, 'Catatan pengujian.');

        $this->admin();
        $table = Livewire::test(ListPinjamans::class)->assertSeeInOrder([
            'Dalam proses', 'Berjalan', 'Lunas', 'Ditolak', 'Semua',
        ])->assertDontSee('Perlu tindakan saya')
            ->assertCanSeeTableRecords([$documents, $salary, $chair, $disbursement, $rejection, $outside])
            ->assertCanNotSeeTableRecords([$rejected])
            ->assertTableActionVisible('view', $documents)
            ->assertTableActionHidden('checkDocuments', $documents)
            ->assertTableActionHidden('verify', $salary)
            ->assertTableActionHidden('approve', $chair)
            ->assertTableActionHidden('reject', $rejection)
            ->assertTableActionHidden('disburse', $disbursement);
        $table->filterTable('status', 'juru_bayar')->assertCanSeeTableRecords([$salary])
            ->assertCanNotSeeTableRecords([$documents, $chair, $disbursement, $rejection]);
        $table->filterTable('status', 'ketua_primkop')->assertCanSeeTableRecords([$chair])
            ->assertCanNotSeeTableRecords([$documents, $salary, $disbursement, $rejection]);
        $table->filterTable('status', Pinjaman::PENDING_REJECTION)->assertCanSeeTableRecords([$rejection])
            ->assertCanNotSeeTableRecords([$documents, $salary, $chair, $disbursement]);

        foreach ([
            [$head, $documents, $outside],
            [$payer, $salary, $documents],
            [$this->loanOfficer('ketua_primkop'), $chair, $salary],
        ] as [$officer, $inQueue, $outOfQueue]) {
            $this->actingAs($officer);
            $table = Livewire::test(ListPinjamans::class)
                ->assertSeeInOrder(['Perlu tindakan saya', 'Dalam proses', 'Berjalan', 'Lunas', 'Ditolak', 'Semua'])
                ->assertCanSeeTableRecords([$inQueue])->assertCanNotSeeTableRecords([$outOfQueue])
                ->set('activeTab', 'diajukan')->assertCanSeeTableRecords([$inQueue]);
            if ($officer->role !== 'juru_bayar') {
                $table->assertCanNotSeeTableRecords([$outOfQueue]);
            }
        }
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
        $head = $this->loanOfficer('kepala_unit', $loan->jenis);
        $this->actingAs($head);
        Livewire::test(ListPinjamans::class)->callTableAction('checkDocuments', $loan)->assertHasNoTableActionErrors();
        $this->assertSame('diajukan', $loan->fresh()->status);
        $this->actingAs($this->loanOfficer('juru_bayar'));
        Livewire::test(ListPinjamans::class)->searchTable($loan->anggota->user->nip)
            ->assertCanSeeTableRecords([$loan])->callTableAction('verify', $loan)->assertHasNoTableActionErrors();
        $this->actingAs($head);
        $this->assertSame('disetujui', $loan->fresh()->status);
        $this->assertSame('2026-01-31', $loan->fresh()->tanggal_disetujui->toDateString());
        $this->assertSame(0, $loan->angsurans()->count());
        $this->travelTo(CarbonImmutable::parse('2026-02-04'));
        $relation = Livewire::test(AngsuransRelationManager::class, ['ownerRecord' => $loan->fresh(), 'pageClass' => ViewPinjaman::class])->assertCountTableRecords(0);
        Livewire::test(ViewPinjaman::class, ['record' => (string) $loan->id])
            ->assertSee('Estimasi pokok per bulan')->assertSee('Estimasi jasa per bulan')
            ->callAction(TestAction::make('disburse')->schemaComponent('payrollReview', 'content'), data: ['tanggal_pencairan' => '2026-01-31'])
            ->assertHasNoActionErrors()->assertDispatched('loan-updated')
            ->assertSee('Pokok angsuran berikutnya')->assertSee('Jasa angsuran berikutnya')
            ->assertSee('Total angsuran berikutnya')->assertSee('Rp 343.333');
        $loan->refresh();
        $this->assertSame('berjalan', $loan->status);
        $this->assertSame('2026-01-31', $loan->tanggal_pencairan->toDateString());
        $rows = $loan->angsurans()->orderBy('angsuran_ke')->get();
        $this->assertCount(3, $rows);
        $relation->dispatch('loan-updated')->assertCanSeeTableRecords($rows)->assertTableActionVisible('markPaid', $rows->first())
            ->assertDontSeeHtml('fi-ta-record-checkbox');
        $this->assertSame([333333, 333333, 333335], $rows->pluck('pokok')->all());
        $this->assertSame(1000001, $rows->sum('pokok'));
        $this->assertSame([10000, 10000, 10000], $rows->pluck('bunga')->all());
        $this->assertSame(['2026-02-28', '2026-03-31', '2026-04-30'], $rows->map(fn ($row): string => $row->jatuh_tempo->toDateString())->all());
        $this->assertSame(['belum'], $rows->pluck('status')->unique()->values()->all());
        $this->assertFalse(PinjamanResource::canEdit($loan));
        $this->assertFalse(PinjamanResource::canCreate());
        $this->actingAs($loan->anggota->user)->get('/anggota/pinjaman/'.$loan->id)->assertOk()->assertSee('Unit Simpan Pinjam Anggota');
        $this->assertSame([1000001, 1000001, 0], array_column($this->get('/anggota')->assertOk()->viewData('stats')['pinjaman'], 'amount'));
        $this->travelBack();
    }

    public function test_shop_unit_head_can_check_berkas_and_record_disbursement_from_the_loan_queue(): void
    {
        $this->admin();
        $loan = $this->loan('toko');
        Event::fake([MemberDataChanged::class]);

        $head = $this->loanOfficer('kepala_unit', $loan->jenis);
        $this->actingAs($head);
        Livewire::test(ListPinjamans::class)->callTableAction('checkDocuments', $loan)
            ->assertNotified('Pemeriksaan berkas dicatat.');
        $this->actingAs($this->loanOfficer('juru_bayar'));
        app(AdminLoans::class)->verify($loan);
        $this->actingAs($head);
        $queue = Livewire::test(ListPinjamans::class)->assertSet('activeTab', 'perlu_cek_berkas');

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

        Livewire::test(ListPinjamans::class)->filterTable('status', 'disetujui')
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
        Livewire::test(ListPinjamans::class)->assertSet('activeTab', 'perlu_cek_berkas')
            ->callTableAction('disburse', $loan)
            ->assertNotified('Pencairan belum dapat dicatat');

        $this->assertSame('disetujui', $loan->refresh()->status);
        $this->assertNull($loan->tanggal_pencairan);
        $this->assertSame(1, $loan->angsurans()->count());
    }

    public function test_legacy_approved_loan_reschedules_full_unpaid_placeholder_on_actual_disbursement(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-31'));
        $this->admin();
        $loan = $this->loan();
        $loan->update(['status' => 'disetujui', 'tanggal_disetujui' => '2026-01-31']);
        $loan->angsurans()->createMany(app(LoanSimulator::class)->schedule(
            $loan->jumlah, $loan->tenor_bulan, $loan->bunga_persen_per_bulan, CarbonImmutable::parse('2026-01-31'),
        ));
        $ids = $loan->angsurans()->orderBy('angsuran_ke')->pluck('id')->all();
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));
        app(AdminLoans::class)->disburse($loan, '2026-03-31');
        $this->assertSame($ids, $loan->angsurans()->orderBy('angsuran_ke')->pluck('id')->all());
        $this->assertSame('2026-04-30', $loan->angsurans()->orderBy('angsuran_ke')->firstOrFail()->jatuh_tempo->toDateString());
        $this->assertSame('berjalan', $loan->status);
    }

    #[TestWith(['2026-01-31', ['2026-02-28', '2026-03-31', '2026-04-30'], 'Tanggal pencairan lebih awal dari tanggal persetujuan.'])]
    #[TestWith(['2026-03-31', ['2026-04-30', '2026-05-31', '2026-06-30'], 'Tanggal pencairan setelah hari ini.'])]
    public function test_kanit_can_record_past_or_future_disbursement_and_schedule_uses_the_selected_date(string $date, array $dueDates, string $notice): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-02-15 18:00:00', 'UTC'));
        $this->admin();
        $loan = $this->approveLoan($this->loan());
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));
        $queue = Livewire::test(ListPinjamans::class)->assertSet('activeTab', 'perlu_cek_berkas')
            ->mountTableAction('disburse', $loan)
            ->assertActionMounted(TestAction::make('disburse')->table($loan));
        $this->assertSame('Catat pencairan untuk pinjaman '.$loan->kode.' milik '.$loan->anggota->nama.'?', $queue->instance()->getMountedAction()->getModalDescription());
        $dateField = function () use ($queue) {
            $instance = $queue->instance();

            return $instance->{$instance->getMountedActionSchemaName()}->getFlatFields()['tanggal_pencairan'];
        };
        $picker = $dateField();
        $this->assertSame('Gunakan tanggal dana benar-benar disalurkan.', $picker->getChildSchema($picker::BELOW_CONTENT_SCHEMA_KEY)->getComponents()[0]->getContent());
        $this->assertStringStartsWith('2026-02-16', (string) $picker->getState());
        $this->assertFalse($picker->isNative());
        $this->assertSame('id', $picker->getLocale());
        $this->assertSame('d M Y', $picker->getDisplayFormat());
        $html = $picker->toEmbeddedHtml();
        $this->assertStringContainsString('primkop-disbursement-date', $html);
        $this->assertStringContainsString('aria-label="Buka kalender untuk Tanggal pencairan"', $html);
        $this->assertMatchesRegularExpression('/fi-fo-date-time-picker-panel.*Gunakan tanggal dana benar-benar disalurkan\./s', $html);

        $queue->fillForm(['tanggal_pencairan' => $date]);
        $picker = $dateField();
        $this->assertSame($notice.' Jadwal angsuran akan dihitung dari tanggal yang dipilih.', $picker->getChildSchema($picker::BELOW_CONTENT_SCHEMA_KEY)->getComponents()[0]->getContent());
        $queue->call('callMountedAction')
            ->assertHasNoTableActionErrors()
            ->assertNotified('Pencairan dicatat dan jadwal angsuran dibuat.');

        $this->assertSame('berjalan', $loan->refresh()->status);
        $this->assertSame($date, $loan->tanggal_pencairan->toDateString());
        $this->assertSame($dueDates, $loan->angsurans()->orderBy('angsuran_ke')->get()->map(fn ($row) => $row->jatuh_tempo->toDateString())->all());
    }

    public function test_disbursement_requires_a_valid_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-31'));
        $this->admin();
        $loan = $this->approveLoan($this->loan());
        $service = app(AdminLoans::class);
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));

        Livewire::test(ListPinjamans::class)->assertSet('activeTab', 'perlu_cek_berkas')
            ->callTableAction('disburse', $loan, data: ['tanggal_pencairan' => null])
            ->assertHasTableActionErrors(['tanggal_pencairan' => 'required']);
        $this->assertInvalid(fn () => $service->disburse($loan, ''), 'tanggal_pencairan');
        $this->assertInvalid(fn () => $service->disburse($loan, '2026-02-30'), 'tanggal_pencairan');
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
        $this->assertInvalid(fn () => $service->checkDocuments($loan), 'status');
        $this->assertInvalid(fn () => $service->reject($loan, 'Terlambat'), 'status');
        $service->disburse($loan);
        $before = $loan->angsurans()->get()->toArray();
        $this->assertInvalid(fn () => $service->disburse($loan), 'status');
        $this->assertSame($before, $loan->angsurans()->get()->toArray());
        $rejected = $this->loan();
        $this->actingAs($unitHead);
        $service->checkDocuments($rejected);
        $this->actingAs($payrollOfficer);
        Livewire::test(ListPinjamans::class)->assertTableActionHasLabel('reject', 'Tidak mencukupi', $rejected)
            ->callTableAction('reject', $rejected, ['catatan_admin' => 'Saldo gaji tidak cukup'])->assertHasNoTableActionErrors();
        $this->assertSame(Pinjaman::PENDING_REJECTION, $rejected->fresh()->status);
        $this->assertSame('juru_bayar', $rejected->fresh()->rejected_by);
        $this->assertSame('Saldo gaji tidak cukup', $rejected->fresh()->rejection_note);
        $this->assertSame($payrollOfficer->id, $rejected->fresh()->rejection_requested_by);
        $this->assertNull($rejected->fresh()->rejection_reason);
        $this->actingAs($rejected->anggota->user)->get('/anggota/pinjaman/'.$rejected->id)
            ->assertOk()->assertSee('Menunggu konfirmasi Kanit')->assertDontSee('Saldo gaji tidak cukup');
        $this->actingAs($unitHead);
        Livewire::test(ListPinjamans::class)->assertSet('activeTab', 'perlu_cek_berkas')
            ->assertTableColumnFormattedStateSet('status', 'Penolakan dari Juru Bayar', $rejected)
            ->assertTableActionHasLabel('reject', 'Tetapkan penolakan', $rejected)
            ->callTableAction('reject', $rejected, ['catatan_admin' => 'Kapasitas potongan tidak mencukupi'])->assertHasNoTableActionErrors();
        $this->assertSame('ditolak', $rejected->fresh()->status);
        $this->assertSame($unitHead->id, $rejected->fresh()->ditolak_oleh);
        $this->assertSame('Kapasitas potongan tidak mencukupi', $rejected->fresh()->rejection_reason);
        $this->assertInvalid(fn () => $service->checkDocuments($rejected), 'status');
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

    public function test_row_payments_can_close_the_loan_and_reject_foreign_or_paid_installments(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-15 12:00:00', config('filament.admin_timezone')));
        $this->admin();
        $admin = auth()->user();
        $payrollOfficer = $this->loanOfficer('juru_bayar');
        $loan = $this->loan();
        $service = app(AdminLoans::class);
        $this->approveLoan($loan);
        $unitHead = $this->loanOfficer('kepala_unit', $loan->jenis);
        $this->actingAs($unitHead);
        $service->disburse($loan, today()->subMonthNoOverflow()->toDateString());
        $first = $loan->angsurans()->firstOrFail();
        $this->actingAs($admin);
        try {
            $service->markPaid($loan, [$first->id], today()->toDateString());
            $this->fail('Admin tidak boleh mencatat angsuran bulanan.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->actingAs($payrollOfficer);
        try {
            $service->markPaid($loan, [$first->id], today()->toDateString());
            $this->fail('Juru Bayar tidak boleh mencatat angsuran.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame('belum', $first->fresh()->status);

        $this->actingAs($unitHead);
        $later = $loan->angsurans()->where('angsuran_ke', 2)->sole();
        $this->assertInvalid(fn () => $service->markPaid($loan, [$later->id], today()->toDateString()), 'ids');
        $this->assertSame('belum', $later->fresh()->status);
        Livewire::test(AngsuransRelationManager::class, ['ownerRecord' => $loan, 'pageClass' => ViewPinjaman::class])
            ->assertTableActionHidden('markPaid', $later)
            ->callTableAction('markPaid', $first, ['tanggal_bayar' => today()->toDateString()])
            ->assertHasNoTableActionErrors()->assertNotified('Angsuran ditandai terbayar.');
        $this->assertSame('lunas', $first->fresh()->status);
        $this->assertSame(today()->toDateString(), $first->fresh()->tanggal_bayar->toDateString());
        $this->assertSame('berjalan', $loan->fresh()->status);
        $this->assertInvalid(fn () => $service->markPaid($loan, [$first->id], today()->toDateString()), 'ids');
        $other = $this->loan();
        $this->actingAs($admin);
        $this->approveLoan($other);
        $this->actingAs($unitHead);
        $service->disburse($other);
        $this->actingAs($unitHead);
        $this->assertInvalid(fn () => $service->markPaid($loan, [$other->angsurans()->firstOrFail()->id], today()->toDateString()), 'ids');
        $next = $loan->angsurans()->where('status', '!=', 'lunas')->orderBy('angsuran_ke')->firstOrFail();
        $component = Livewire::test(AngsuransRelationManager::class, ['ownerRecord' => $loan->fresh(), 'pageClass' => ViewPinjaman::class])
            ->assertTableActionHidden('markPaid', $first->fresh())
            ->assertDontSeeHtml('fi-ta-record-checkbox')
            ->mountTableAction('markPaid', $next)
            ->fillForm(['jenis_pembayaran' => 'lunas_sekaligus']);
        $instance = $component->instance();
        $preview = $instance->{$instance->getMountedActionSchemaName()}->getComponent('paymentPreview');
        $this->assertStringContainsString('Status pinjaman akan menjadi', $preview->toHtml());
        $component->callMountedAction()->assertHasNoTableActionErrors()
            ->assertNotified('Angsuran ditandai terbayar.');
        $this->assertSame('lunas', $loan->fresh()->status);
        $this->assertSame(2, $loan->angsurans()->where('status', 'lunas')->count());
        $this->assertDatabaseHas('angsurans', [
            'pinjaman_id' => $loan->id, 'jenis_pembayaran' => 'lunas_sekaligus', 'pokok' => 666668, 'bunga' => 0,
        ]);
        $this->assertSame(0, app(MemberOverview::class)->loanSummary($loan->anggota)['active_remaining']);
        $this->actingAs($loan->anggota->user)->get('/anggota/pinjaman/'.$loan->id)->assertOk()->assertSee('Lunas')->assertSee('Terbayar');
        $this->assertSame([0, 1000001, 0], array_column($this->get('/anggota')->assertOk()->viewData('stats')['pinjaman'], 'amount'));
    }

    public function test_payment_modal_previews_each_payment_type_and_validates_extra_principal(): void
    {
        $this->admin();
        $loan = $this->approveLoan($this->loan());
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));
        $service = app(AdminLoans::class);
        $service->disburse($loan);
        $first = $loan->angsurans()->orderBy('angsuran_ke')->firstOrFail();
        $date = today(config('filament.admin_timezone'))->toDateString();
        $before = $loan->angsurans()->orderBy('angsuran_ke')->get()->toArray();

        $component = Livewire::test(AngsuransRelationManager::class, ['ownerRecord' => $loan, 'pageClass' => ViewPinjaman::class])
            ->mountTableAction('markPaid', $first);
        $instance = $component->instance();
        $dateField = $instance->{$instance->getMountedActionSchemaName()}->getFlatFields()['tanggal_bayar'];
        $this->assertStringContainsString('aria-label="Buka kalender untuk Tanggal pembayaran"', $dateField->toEmbeddedHtml());
        $preview = function () use ($component) {
            $instance = $component->instance();

            return $instance->{$instance->getMountedActionSchemaName()}->getComponent('paymentPreview');
        };
        $plan = $preview()->getViewData()['plan'];
        $this->assertSame([1, 3, 333333, 10000, 343333, 666668, 2], array_map(fn ($key) => $plan[$key], [
            'installment_number', 'term', 'principal', 'interest', 'total', 'remaining_principal', 'remaining_installments',
        ]));
        $this->assertStringContainsString('Rp 343.333', $preview()->toHtml());

        $component->fillForm(['jenis_pembayaran' => 'lunas_sekaligus']);
        $plan = $preview()->getViewData()['plan'];
        $this->assertSame([1000001, 10000, 1010001, 0], [$plan['principal'], $plan['interest'], $plan['total'], $plan['remaining_principal']]);
        $this->assertStringContainsString('Status pinjaman akan menjadi', $preview()->toHtml());

        $component->fillForm(['jenis_pembayaran' => 'tenor_maju', 'pokok_tambahan' => '400.000']);
        $plan = $preview()->getViewData()['plan'];
        $this->assertSame([343333, 400000, 743333, 266668, 1], [$plan['monthly_total'], $plan['extra'], $plan['total'], $plan['remaining_principal'], $plan['remaining_installments']]);
        $component->fillForm(['pokok_tambahan' => '666.668']);
        $this->assertStringContainsString('Pertimbangkan pilihan', $preview()->toHtml());
        $this->assertSame(0, $preview()->getViewData()['plan']['remaining_principal']);

        foreach ([0, -1, 666669] as $invalid) {
            $this->assertInvalid(fn () => $service->previewPayment($loan, $first->id, $date, 'tenor_maju', $invalid), 'pokok_tambahan');
            $this->assertInvalid(fn () => $service->markPaid($loan, [$first->id], $date, 'tenor_maju', $invalid), 'pokok_tambahan');
        }
        $component->fillForm(['pokok_tambahan' => '666.669']);
        $this->assertStringContainsString('Tambahan pokok melebihi sisa pokok', $preview()->toHtml());
        $this->assertSame($before, $loan->angsurans()->orderBy('angsuran_ke')->get()->toArray());
        $this->assertSame('berjalan', $loan->fresh()->status);
    }

    public function test_payment_modal_shows_the_scheduled_installment_and_initial_zero_extra_preview(): void
    {
        $this->admin();
        $loan = $this->approveLoan($this->loan());
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));
        app(AdminLoans::class)->disburse($loan);
        $first = $loan->angsurans()->orderBy('angsuran_ke')->firstOrFail();

        $component = Livewire::test(AngsuransRelationManager::class, ['ownerRecord' => $loan, 'pageClass' => ViewPinjaman::class])
            ->mountTableAction('markPaid', $first);
        $schema = function () use ($component) {
            $instance = $component->instance();

            return $instance->{$instance->getMountedActionSchemaName()};
        };
        $scheduled = $schema()->getComponent('scheduledPayment')->toHtml();
        foreach (['Angsuran bulan ini', '1 dari 3', 'Rp 333.333', 'Rp 10.000', 'Rp 343.333'] as $text) {
            $this->assertStringContainsString($text, $scheduled);
        }

        $component->fillForm(['jenis_pembayaran' => 'lunas_sekaligus']);
        $payoff = $schema()->getComponent('scheduledPayment')->toHtml();
        foreach (['Rincian pelunasan', 'Rp 1.000.001', 'Jasa bulan berjalan', 'Rp 10.000'] as $text) {
            $this->assertStringContainsString($text, $payoff);
        }
        $this->assertStringNotContainsString('Angsuran bulan ini', $payoff);

        $component->fillForm(['jenis_pembayaran' => 'tenor_maju']);
        $field = $schema()->getFlatFields()['pokok_tambahan'];
        $this->assertSame('0', (string) $field->getState());
        $this->assertSame('Dibayar di luar angsuran bulan ini. Mengurangi sisa pokok dan memperpendek jadwal.', $field->getChildSchema($field::BELOW_CONTENT_SCHEMA_KEY)->getComponents()[0]->getContent());
        $preview = $schema()->getComponent('paymentPreview');
        $this->assertNull($preview->getViewData()['error']);
        foreach (['Rincian pembayaran', 'Total diterima', 'Rp 343.333', 'Rp 0', 'Rp 666.668', '2 angsuran'] as $text) {
            $this->assertStringContainsString($text, $preview->toHtml());
        }

        $component->fillForm(['pokok_tambahan' => '400.000']);
        $this->assertSame($scheduled, $schema()->getComponent('scheduledPayment')->toHtml());
        $updatedPreview = $schema()->getComponent('paymentPreview')->toHtml();
        foreach (['Rp 743.333', 'Rp 266.668', '1 angsuran'] as $text) {
            $this->assertStringContainsString($text, $updatedPreview);
        }
    }

    public function test_extra_principal_shortens_schedule_and_preserves_flat_interest(): void
    {
        $this->admin();
        $loan = $this->approveLoan($this->loan());
        $head = $this->loanOfficer('kepala_unit', $loan->jenis);
        $this->actingAs($head);
        $service = app(AdminLoans::class);
        $service->disburse($loan);
        [$first, $second, $third] = $loan->angsurans()->orderBy('angsuran_ke')->get()->all();
        $date = today()->toDateString();
        $this->assertInvalid(fn () => $service->markPaid($loan, [$second->id], $date, 'tenor_maju', 400000), 'ids');
        $this->assertInvalid(fn () => $service->markPaid($loan, [$first->id], $date, 'tenor_maju', 666669), 'pokok_tambahan');
        $component = Livewire::test(AngsuransRelationManager::class, ['ownerRecord' => $loan, 'pageClass' => ViewPinjaman::class])
            ->mountTableAction('markPaid', $first);
        $schemaName = $component->instance()->getMountedActionSchemaName();
        foreach ([
            'biasa' => 'Sesuai jadwal. Tenor berkurang 1 bulan.',
            'lunas_sekaligus' => 'Sisa pokok + jasa bulan berjalan. Pinjaman menjadi Lunas.',
            'tenor_maju' => 'Angsuran bulan ini ditambah pembayaran pokok. Jadwal menjadi lebih pendek.',
        ] as $type => $expectedHelp) {
            $component->fillForm(['jenis_pembayaran' => $type]);
            $field = $component->instance()->{$schemaName}->getFlatFields()['jenis_pembayaran'];
            $help = $field->getChildSchema($field::BELOW_CONTENT_SCHEMA_KEY)->getComponents()[0];
            $this->assertSame($expectedHelp, $help->getContent());
        }
        $component->fillForm(['tanggal_bayar' => $date, 'pokok_tambahan' => 400000])
            ->call('callMountedAction')
            ->assertHasNoTableActionErrors();
        $this->assertSame(733333, $first->fresh()->pokok);
        $this->assertSame(10000, $first->fresh()->bunga);
        $this->assertSame(400000, (int) $first->fresh()->pokok_tambahan);
        $this->assertSame(266668, $second->fresh()->pokok);
        $this->assertSame(10000, $second->fresh()->bunga);
        $this->assertNull($third->fresh());
        $this->assertSame(1, $loan->angsurans()->where('status', 'belum')->count());
        $this->assertSame('berjalan', $loan->fresh()->status);
        $this->assertSame(['principal' => 266668, 'interest' => 10000, 'total' => 276668, 'estimated' => false],
            app(MemberOverview::class)->loanDetail($loan->anggota, $loan->id)['monthly_installment']);
        $service->markPaid($loan, [$second->id], $date);
        $this->assertSame('lunas', $loan->fresh()->status);
        $this->assertSame($loan->jumlah, (int) $loan->angsurans()->sum('pokok'));
    }

    public function test_payoff_records_only_remaining_principal_and_current_month_interest(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-31'));
        $this->admin();
        $loan = $this->approveLoan($this->loan());
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));
        $service = app(AdminLoans::class);
        $service->disburse($loan);
        [$first, $second, $third] = $loan->angsurans()->orderBy('angsuran_ke')->get()->all();
        $this->travelTo(CarbonImmutable::parse('2026-02-28'));
        $service->markPaid($loan, [$first->id], '2026-02-28');
        $sameMonth = $service->previewPayment($loan, $second->id, '2026-02-28', 'lunas_sekaligus');
        $this->assertSame(0, $sameMonth['interest']);
        $this->assertSame(666668, $sameMonth['total']);
        $this->travelTo(CarbonImmutable::parse('2026-03-15'));
        $service->markPaid($loan, [$second->id], '2026-03-15', 'lunas_sekaligus');
        $this->assertSame('lunas', $loan->fresh()->status);
        $this->assertSame(666668, $second->fresh()->pokok);
        $this->assertSame(10000, $second->fresh()->bunga);
        $this->assertSame(676668, $second->fresh()->total);
        $this->assertSame('lunas_sekaligus', $second->fresh()->jenis_pembayaran);
        $this->assertSame(343333, $first->fresh()->total);
        $this->assertNull($third->fresh());
        Livewire::test(AngsuransRelationManager::class, ['ownerRecord' => $loan->refresh(), 'pageClass' => ViewPinjaman::class])
            ->assertTableColumnFormattedStateSet('status', 'Terbayar', $first)
            ->assertTableColumnFormattedStateSet('status', 'Terbayar', $second);
        $detail = app(MemberOverview::class)->loanDetail($loan->anggota, $loan->id);
        $this->assertSame(0, $detail['remaining']);
        $this->assertSame('Lunas', $detail['status']);
        $this->assertSame(['Terbayar', 'Terbayar'], array_column($detail['schedule'], 'status'));
    }

    public function test_chair_rejection_requires_final_reason_from_matching_unit_and_unit_can_reject_incomplete_files(): void
    {
        $this->admin();
        $loan = $this->loan(PinjamanJenis::USP_KHUSUS);
        $head = $this->loanOfficer('kepala_unit', $loan->jenis);
        $service = app(AdminLoans::class);
        $this->actingAs($head);
        $service->checkDocuments($loan);
        $this->actingAs($this->loanOfficer('juru_bayar'));
        $service->verify($loan);
        $chair = $this->loanOfficer('ketua_primkop');
        $this->actingAs($chair);
        $service->reject($loan, 'Catatan pemeriksaan Ketua');
        $this->assertSame(Pinjaman::PENDING_REJECTION, $loan->status);
        $this->assertSame($chair->id, $loan->rejection_requested_by);
        $this->assertNull($loan->tanggal_disetujui);
        $this->assertInvalid(fn () => $service->reject($loan, 'Kedua kali'), 'status');
        $this->actingAs($head);
        Livewire::test(ListPinjamans::class)->assertTableColumnFormattedStateSet('status', 'Penolakan dari Ketua', $loan);
        $service->reject($loan, 'Pengajuan tidak mendapat persetujuan akhir.');
        $this->assertSame('ketua_primkop', $loan->rejected_by);
        $this->assertSame($head->id, $loan->ditolak_oleh);
        $this->assertSame('ditolak', $loan->status);
        $incomplete = $this->loan(PinjamanJenis::USP_KHUSUS);
        $service->reject($incomplete, 'Berkas belum lengkap.');
        $this->assertSame('ditolak', $incomplete->status);
        $this->assertSame('kepala_unit', $incomplete->rejected_by);
        $this->assertSame('Berkas belum lengkap.', $incomplete->rejection_reason);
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
        $this->get('/admin')->assertRedirect('/admin/pinjaman');
        $this->assertFalse(Dashboard::canAccess());
        $this->assertInvalid(fn () => $service->verify($special), 'status');
        Livewire::test(ListPinjamans::class)->assertCanNotSeeTableRecords([$ordinary, $special]);

        $this->actingAs($wrongHead);
        $this->get('/admin/pinjaman/'.$special->id)->assertNotFound();
        $this->get(route('admin.pinjaman.akad', $special))->assertForbidden();
        try {
            $service->checkDocuments($special);
            $this->fail('Kepala Unit lain tidak boleh memeriksa pengajuan.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->actingAs($rightHead);
        $this->get('/admin/pinjaman')->assertOk()->assertSee('Primkop Kepala Unit · Unit Simpan Pinjam Khusus');
        Livewire::test(ViewPinjaman::class, ['record' => $special->getRouteKey()])
            ->callAction(TestAction::make('checkDocuments')->schemaComponent('payrollReview', 'content'))
            ->assertHasNoActionErrors();
        $this->assertSame($rightHead->id, $special->refresh()->berkas_diperiksa_oleh);
        $this->assertInvalid(fn () => $service->disburse($special), 'status');

        $this->actingAs($payer);
        Livewire::test(ListPinjamans::class)->assertCanSeeTableRecords([$special])->assertCanNotSeeTableRecords([$ordinary])
            ->callTableAction('verify', $special)->assertHasNoTableActionErrors();
        $this->assertSame($payer->id, $special->refresh()->diperiksa_oleh);
        $this->assertSame('diajukan', $special->status);
        $this->assertInvalid(fn () => $service->verify($special), 'status');
        Event::assertNotDispatched(MemberDataChanged::class, fn ($event) => $event->type === 'loan.disetujui');

        $this->flushSession()->actingAs($chair);
        Livewire::test(ListPinjamans::class)->assertCanSeeTableRecords([$special])->assertCanNotSeeTableRecords([$ordinary]);
        Livewire::test(ViewPinjaman::class, ['record' => $special->getRouteKey()])
            ->callAction(TestAction::make('approve')->schemaComponent('payrollReview', 'content'))
            ->assertHasNoActionErrors();
        $this->assertSame('disetujui', $special->refresh()->status);
        $this->assertSame($chair->id, $special->disetujui_ketua_oleh);
        Event::assertDispatched(MemberDataChanged::class, fn (MemberDataChanged $event): bool => $event->type === 'loan.disetujui' && $event->id === $special->id);

        $this->flushSession()->actingAs($rightHead);
        Livewire::test(ListPinjamans::class)->assertSet('activeTab', 'perlu_cek_berkas')->assertTableActionVisible('disburse', $special)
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

        $this->assertSame('filament.admin.pages.dashboard', AuthController::dashboardRoute($chair));
        $this->actingAs($chair)->get('/admin')->assertRedirect($url);
        $this->actingAs($chair)->get($url)->assertOk()->assertSeeInOrder([
            'Saldo simpanan', 'Rp 240.000', 'Nabung', 'Rp 90.000',
            'Pengajuan tarik simpanan', 'Rp 17.500', 'Pinjaman lintas unit', 'Unit Simpan Pinjam Anggota',
            'SHU per periode', 'Rp 350.000', 'Keanggotaan', 'Struktur pengurus', 'Melapor kepada Pengurus Uji',
        ])->assertSee('Persetujuan Unit Simpan Pinjam Khusus')->assertDontSee($loan->anggota->nama)->assertDontSee($loan->kode);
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
            [$this->loanOfficer('kepala_unit', $shop->jenis), $shop, 'Primkop Kepala Unit · Unit Toko'],
            [$this->loanOfficer('kepala_unit', $regular->jenis), $regular, 'Primkop Kepala Unit · Unit Simpan Pinjam Anggota'],
            [$this->loanOfficer('kepala_unit', $special->jenis), $special, 'Primkop Kepala Unit · Unit Simpan Pinjam Khusus'],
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

    public function test_payroll_officer_can_log_in_and_check_salary_but_only_unit_head_records_installment(): void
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
            ->assertRedirect('/admin');
        $this->get('/admin')->assertRedirect('/admin/pinjaman');
        $this->assertAuthenticatedAs($payer);
        $pending = $this->loan();
        $review = $this->loan();
        $head = $this->loanOfficer('kepala_unit', $pending->jenis);
        $this->actingAs($head);
        app(AdminLoans::class)->checkDocuments($pending);
        app(AdminLoans::class)->checkDocuments($review);
        $this->actingAs($payer);
        $reviewed = app(AdminLoans::class)->verify($review);
        $this->get('/admin/pinjaman')->assertOk()
            ->assertSeeHtml('class="primkop-payroll-nav" aria-label="Primkop Juru Bayar"')->assertSee('Daftar')
            ->assertDontSee('fi-global-search-ctn')->assertSee('fi-ta-search-field')
            ->assertDontSee('Buka atau tutup sidebar')
            ->assertSee('Primkop Juru Bayar')->assertDontSee('Primkop Admin')
            ->assertDontSee('Periksa pengajuan')->assertDontSee('Catat angsuran')->assertDontSee('Semua pinjaman')
            ->assertSeeInOrder(['Perlu tindakan saya', 'Berjalan', 'Lunas', 'Ditolak', 'Semua'])
            ->assertSee('Akun saya')->assertSeeHtml('href="'.route('filament.admin.pages.akun-saya').'"');
        $this->get('/admin/akun-saya')->assertOk()
            ->assertSeeHtml('class="primkop-payroll-nav" aria-label="Primkop Juru Bayar"')
            ->assertSee('Konfirmasi kata sandi baru');
        $this->get('/admin/pinjaman/'.$pending->id)->assertOk()
            ->assertSeeHtml('class="primkop-payroll-loan-header"')
            ->assertSee('Ringkasan pinjaman')
            ->assertSee('Tenor')
            ->assertSee('3 bulan')
            ->assertSee('Menunggu validasi gaji')
            ->assertSee('Pemeriksaan pengajuan')
            ->assertSee('Gaji mencukupi')
            ->assertSee('Kembali');
        Livewire::test(ListPinjamans::class)->assertSet('activeTab', 'perlu_diperiksa')
            ->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$loan, $reviewed])
            ->set('activeTab', 'berjalan')->assertCanSeeTableRecords([$loan])->assertCanNotSeeTableRecords([$pending])
            ->set('activeTab', 'semua')->searchTable($pending->kode)
            ->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$loan, $reviewed]);
        Livewire::test(ViewPinjaman::class, ['record' => $pending->getRouteKey()])
            ->callAction(TestAction::make('verify')->schemaComponent('payrollReview', 'content'))
            ->assertHasNoActionErrors()
            ->assertSee('Menunggu pencairan')
            ->assertDontSee('Pemeriksaan pengajuan');
        $first = $loan->angsurans()->orderBy('angsuran_ke')->firstOrFail();
        Livewire::test(AngsuransRelationManager::class, ['ownerRecord' => $loan, 'pageClass' => ViewPinjaman::class])
            ->assertTableActionHidden('markPaid', $first)->assertDontSeeHtml('fi-ta-record-checkbox');
        $this->actingAs($head);
        Livewire::test(AngsuransRelationManager::class, ['ownerRecord' => $loan, 'pageClass' => ViewPinjaman::class])
            ->callTableAction('markPaid', $first, ['tanggal_bayar' => today()->toDateString()])
            ->assertHasNoTableActionErrors();

        $this->assertSame($head->id, $first->refresh()->dicatat_oleh);
        $this->assertSame('lunas', $first->status);
        $this->assertSame(666668, app(MemberOverview::class)->loanSummary($loan->anggota)['active_remaining']);
    }
}
