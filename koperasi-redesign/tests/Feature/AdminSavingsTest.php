<?php

namespace Tests\Feature;

use App\AdminOverview;
use App\AdminSavings;
use App\Filament\Resources\Anggotas\Pages\ViewAnggota;
use App\Filament\Resources\Anggotas\RelationManagers\SimpananTransaksisRelationManager;
use App\Filament\Resources\SimpananTransaksis\Pages\ImportSimpanan;
use App\Filament\Resources\SimpananTransaksis\Pages\ListSimpananTransaksis;
use App\Filament\Resources\SimpananTransaksis\SimpananTransaksiResource;
use App\MemberOverview;
use App\Models\Anggota;
use App\Models\SimpananTransaksi;
use App\Models\User;
use App\SavingsCsvImporter;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminSavingsTest extends TestCase
{
    use RefreshDatabase;

    private Anggota $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->member = Anggota::factory()->create(['status' => 'aktif', 'user_id' => User::factory()->create(['must_change_password' => false])->id]);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    private function input(array $extra = []): array
    {
        return $extra + ['anggota_id' => $this->member->id, 'jenis' => 'sukarela', 'tipe' => 'setor', 'nominal' => 10000, 'tanggal' => '2025-01-01'];
    }

    private function recordAsUsipa(array $extra = []): SimpananTransaksi
    {
        $actor = auth()->user();
        $this->actingAs($this->loanUnitHead());

        try {
            return app(AdminSavings::class)->record($this->input($extra));
        } finally {
            $this->actingAs($actor);
        }
    }

    public function test_deposit_withdraw_correction_and_member_balances(): void
    {
        $setor = $this->recordAsUsipa();
        $this->recordAsUsipa(['tipe' => 'tarik', 'nominal' => 2000]);
        $this->assertSame(8000, app(MemberOverview::class)->savings($this->member)['summary']['sukarela']);
        $this->actingAs($this->loanUnitHead());
        $this->expectException(ValidationException::class);
        app(AdminSavings::class)->correct($setor, 'Salah pencatatan');
    }

    public function test_nabung_deposits_can_be_recorded_and_imported_by_usipa_unit_head_and_filtered_by_admin(): void
    {
        $admin = auth()->user();
        $this->actingAs($this->loanUnitHead());
        $kind = SimpananTransaksi::SUKARELA_NABUNG;
        $component = Livewire::test(ListSimpananTransaksis::class)->mountAction('record')
            ->assertFormFieldExists('jenis', fn (Select $field): bool => $field->getOptions()[$kind] === 'Nabung')
            ->fillForm($this->input(['jenis' => $kind, 'tanggal' => '2024-01-01']));
        $component->assertFormFieldExists('tipe', fn (Select $field): bool => $field->getOptions() === ['setor' => 'Setor'])
            ->callMountedAction()->assertHasNoActionErrors();

        $deposit = SimpananTransaksi::where('jenis', $kind)->sole();
        $this->assertSame('setor', $deposit->tipe);
        $ordinary = app(AdminSavings::class)->record($this->input());
        Livewire::test(ListSimpananTransaksis::class)->callAction('record', $this->input(['jenis' => $kind, 'tipe' => 'tarik']))
            ->assertHasActionErrors(['tipe']);
        $this->assertDatabaseMissing('simpanan_transaksis', ['jenis' => $kind, 'tipe' => 'tarik']);

        $nrp = '00Ab123/p';
        $this->member->update(['nomor_anggota' => $nrp]);
        $csv = UploadedFile::fake()->createWithContent('nabung.csv', "nip,jenis,jumlah,tanggal,keterangan\n{$nrp},{$kind},50000,2025-02-01,Setoran tambahan\n");
        $importer = app(SavingsCsvImporter::class);
        $preview = $importer->preview($csv->getPathname());
        $this->assertSame(1, $preview['counts']['valid']);
        $this->assertSame($nrp, $preview['valid'][0]['data']['nip']);
        $importer->confirm($importer->storePreview($preview));
        $this->assertDatabaseHas('simpanan_transaksis', ['anggota_id' => $this->member->id, 'jenis' => $kind, 'tipe' => 'setor', 'nominal' => 50000]);
        $overview = app(AdminOverview::class);
        $this->assertSame(10000, $overview->totals()['savings']);
        $this->assertSame(10000, array_sum($overview->monthlySavings(2025)['setor']));
        $this->assertSame([2025], $overview->savingsYears());
        $this->assertSame([2025, 2024], $overview->savingsYears(includeNabung: true));
        $this->get(route('admin.simpanan.template', ['jenis' => $kind]))->assertDownload('templat-setoran.csv');
        $this->actingAs($admin);
        Livewire::test(ListSimpananTransaksis::class)->filterTable('jenis', $kind)
            ->assertCanSeeTableRecords([$deposit])->assertCanNotSeeTableRecords([$ordinary]);
        $this->get(route('admin.export.simpanan', ['jenis' => $kind]))->assertDownload('transaksi-simpanan-'.today()->toDateString().'.xlsx');
    }

    public function test_valid_correction_preserves_original_and_reverses_the_amount(): void
    {
        $original = $this->recordAsUsipa(['jenis' => 'pokok']);
        $this->actingAs($this->loanUnitHead());
        $opposite = app(AdminSavings::class)->correct($original, 'Salah jenis');
        $this->assertSame('tarik', $opposite->tipe);
        $this->assertSame($original->nominal, $opposite->nominal);
        $this->assertSame($original->anggota_id, $opposite->anggota_id);
        $this->assertSame($original->jenis, $opposite->jenis);
        $this->assertSame($original->tanggal->toDateString(), $opposite->tanggal->toDateString());
        $this->assertSame($original->id, $opposite->koreksi_dari_id);
        $this->assertStringContainsString('Salah jenis', $opposite->keterangan);
        $this->assertModelExists($original);
        $this->assertSame(0, app(MemberOverview::class)->savings($this->member)['summary']['pokok']);
        Livewire::test(ListSimpananTransaksis::class)
            ->assertCanSeeTableRecords([$opposite, $original], inOrder: true)
            ->assertSee('Dikoreksi oleh #'.$opposite->id)
            ->assertSee('Koreksi dari #'.$original->id)
            ->assertTableActionHidden('correct', $original)
            ->assertTableActionHidden('correct', $opposite)
            ->assertTableActionDoesNotExist('edit')
            ->assertTableActionDoesNotExist('delete');
        $this->assertFalse(SimpananTransaksiResource::canEdit($original));
        $this->assertFalse(SimpananTransaksiResource::canDelete($original));
    }

    public function test_correction_can_only_be_created_once_and_reversals_cannot_be_corrected(): void
    {
        $original = $this->recordAsUsipa(['jenis' => 'pokok']);
        $this->actingAs($this->loanUnitHead());
        $reversal = app(AdminSavings::class)->correct($original, 'Salah pencatatan');

        foreach ([$original, $original, $reversal] as $transaction) {
            try {
                app(AdminSavings::class)->correct($transaction, 'Koreksi ulang');
                $this->fail('Koreksi kedua dan koreksi atas transaksi pembalik harus ditolak.');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('transaksi yang benar sebagai transaksi baru', $exception->getMessage());
            }
        }

        $this->assertSame(2, SimpananTransaksi::count());
        $this->assertSame(0, app(MemberOverview::class)->savings($this->member)['summary']['pokok']);
    }

    public function test_unique_correction_link_is_enforced_by_database(): void
    {
        $original = $this->recordAsUsipa(['jenis' => 'pokok']);
        $this->actingAs($this->loanUnitHead());
        $reversal = app(AdminSavings::class)->correct($original, 'Salah pencatatan');

        $this->expectException(QueryException::class);
        SimpananTransaksi::create([
            'anggota_id' => $this->member->id,
            'jenis' => $original->jenis,
            'tipe' => 'tarik',
            'nominal' => $original->nominal,
            'tanggal' => today()->toDateString(),
            'sumber' => 'manual',
            'koreksi_dari_id' => $original->id,
            'keterangan' => 'Pembalik duplikat dari test',
        ]);
    }

    public function test_correction_modal_shows_transaction_summary_and_note_action_changes_only_note(): void
    {
        $original = $this->recordAsUsipa([
            'jenis' => 'pokok',
            'nominal' => 12000,
            'tanggal' => '2025-01-01',
            'keterangan' => 'Catatan lama',
        ]);

        $admin = auth()->user();
        Livewire::test(ListSimpananTransaksis::class)
            ->assertTableActionExists('editNote')->assertTableActionHidden('correct', $original);

        $this->actingAs($this->loanUnitHead());
        Livewire::test(ListSimpananTransaksis::class)
            ->assertTableActionVisible('correct', $original)
            ->mountTableAction('correct', $original)
            ->assertMountedActionModalSee([
                'Konfirmasi koreksi transaksi',
                'Pokok Setor Rp 12.000',
                $this->member->nama,
                '01 Jan 2025',
                'membuat transaksi pembalik',
            ]);

        $this->actingAs($admin);
        Livewire::test(ListSimpananTransaksis::class)
            ->callTableAction('editNote', $original, ['keterangan' => 'Catatan diperbarui'])
            ->assertHasNoTableActionErrors();

        $original->refresh();
        $this->assertSame('Catatan diperbarui', $original->keterangan);
        $this->assertSame('pokok', $original->jenis);
        $this->assertSame('setor', $original->tipe);
        $this->assertSame(12000, $original->nominal);
        $this->assertSame('2025-01-01', $original->tanggal->format('Y-m-d'));
        $this->assertSame(1, SimpananTransaksi::count());
    }

    public function test_invalid_transactions_leave_balances_unchanged(): void
    {
        $this->actingAs($this->loanUnitHead());
        app(AdminSavings::class)->record($this->input());
        foreach ([['tipe' => 'tarik', 'nominal' => 10001], ['jenis' => 'pokok', 'tipe' => 'tarik'], ['jenis' => 'wajib', 'tipe' => 'tarik'], ['jenis' => 'khusus', 'tipe' => 'tarik'], ['nominal' => 0], ['nominal' => '1.5'], ['tanggal' => today()->addDay()->toDateString()]] as $invalid) {
            try {
                app(AdminSavings::class)->record($this->input($invalid));
                $this->fail('Transaksi harus ditolak');
            } catch (ValidationException) {
                $this->assertSame(1, SimpananTransaksi::count());
            }
        }
    }

    public function test_csv_validation_duplicates_reimport_and_report(): void
    {
        $admin = auth()->user();
        $nip = $this->member->user->nip;
        $file = UploadedFile::fake()->createWithContent('setoran.csv', "nip,jenis,jumlah,tanggal,keterangan\n{$nip},wajib,5000,2025-02-01,Gaji\n{$nip},wajib,5000,2025-02-01,Ganda\nUNKNOWN,wajib,5,2025-02-01,x\n{$nip},invalid,5,2025-02-01,x\n{$nip},wajib,-5,2025-02-01,x\n");
        $page = $this->uploadSavings($file)
            ->assertSee('Baris valid:')
            ->assertSee($this->member->nama)
            ->assertSee('NIP/NRP tidak dikenal.')
            ->assertSee('sudah ada');
        $token = $page->get('previewToken');
        $this->assertSame(0, SimpananTransaksi::count());
        $preview = app(SavingsCsvImporter::class)->pendingPreview($token);
        $this->assertSame(1, $preview['counts']['valid']);
        $this->assertSame(4, $preview['counts']['errors']);
        $this->assertSame([3, 4, 5, 6], array_column($preview['errors'], 'row'));

        $page->call('confirmImport');
        $this->assertSame(1, SimpananTransaksi::count());
        try {
            app(SavingsCsvImporter::class)->confirm($token);
            $this->fail('Pratinjau yang sudah dikonfirmasi tidak dapat digunakan kembali.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('kedaluwarsa atau sudah digunakan', $exception->getMessage());
        }

        $repeat = $this->uploadSavings(UploadedFile::fake()->createWithContent('setoran.csv', "nip,jenis,jumlah,tanggal,keterangan\n{$nip},wajib,5000,2025-02-01,Gaji\n"));
        $this->assertSame(0, app(SavingsCsvImporter::class)->pendingPreview($repeat->get('previewToken'))['counts']['valid']);
        $this->assertSame(1, SimpananTransaksi::count());
        $this->assertSame(5000, app(MemberOverview::class)->savings($this->member)['summary']['wajib']);
        $this->actingAs($admin);
        Livewire::test(ViewAnggota::class, ['record' => $this->member->id])->assertSee('Rp 5.000');
        $this->actingAs($this->member->user)->get('/anggota/simpanan/wajib')->assertOk()->assertViewHas('summary', fn (array $summary): bool => $summary['wajib'] === 5000);
        $this->get('/admin/simpanan')->assertForbidden();
        $this->get(route('admin.simpanan.template'))->assertForbidden();
    }

    public function test_savings_template_contains_header_and_one_current_example_row(): void
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, ['nip', 'jenis', 'jumlah', 'tanggal', 'keterangan'], ',', '"', '');
        fputcsv($stream, ['000000000000000001', 'wajib', '100000', today()->format('Y-m-d'), 'CONTOH - hapus baris ini'], ',', '"', '');
        rewind($stream);
        $expected = stream_get_contents($stream);
        fclose($stream);

        $this->get(route('admin.simpanan.template'))
            ->assertDownload('templat-setoran.csv')
            ->assertStreamedContent($expected);
    }

    public function test_import_does_not_assign_an_identifier_shared_by_two_members(): void
    {
        $this->actingAs($this->loanUnitHead());
        $this->member->update(['nomor_anggota' => '00Ab123/p']);
        Anggota::factory()->create(['user_id' => User::factory()->create(['nip' => '00Ab123/p'])->id]);
        $file = UploadedFile::fake()->createWithContent('setoran.csv', "nip,jenis,jumlah,tanggal,keterangan\n00Ab123/p,wajib,5000,2025-02-01,Gaji\n");

        $preview = app(SavingsCsvImporter::class)->preview($file->getPathname());

        $this->assertSame(['valid' => 0, 'errors' => 1], $preview['counts']);
        $this->assertDatabaseCount('simpanan_transaksis', 0);
    }

    public function test_importer_ignores_example_rows_without_counting_them_as_skipped(): void
    {
        $nip = $this->member->user->nip;
        $file = UploadedFile::fake()->createWithContent('setoran.csv', "nip,jenis,jumlah,tanggal,keterangan\n000000000000000001,wajib,100000,2026-11-25,CONTOH - hapus baris ini\n{$nip},wajib,5000,2025-02-01,Gaji\n");

        $page = $this->uploadSavings($file);
        $this->assertSame(['valid' => 1, 'errors' => 0], app(SavingsCsvImporter::class)->pendingPreview($page->get('previewToken'))['counts']);
        $this->assertSame(0, SimpananTransaksi::count());
        $page->call('confirmImport');
        $this->assertDatabaseCount('simpanan_transaksis', 1);
        $this->assertDatabaseHas('simpanan_transaksis', ['anggota_id' => $this->member->id, 'nominal' => 5000]);
    }

    public function test_savings_import_page_explains_how_to_fill_and_upload_the_template(): void
    {
        $this->get('/admin/simpanan')->assertOk()->assertDontSee('Impor simpanan');
        $this->get('/admin/simpanan/impor')->assertForbidden();

        $this->actingAs($this->loanUnitHead());
        $this->get('/admin/simpanan')->assertOk()->assertSee('Impor simpanan')->assertDontSee('Unduh templat');
        $this->get('/admin/simpanan/impor')->assertOk()->assertSee([
            'Unduh template',
            route('admin.simpanan.template', ['format' => 'xlsx']),
            'NIP/NRP sebagai teks',
            'bisa diisi dengan pokok, wajib, sukarela, khusus, atau sukarela_nabung',
            'jumlah tanpa titik atau Rp',
            'tanggal dalam format YYYY-MM-DD',
            'Unggah file Excel atau CSV, periksa pratinjau, lalu konfirmasi untuk menyimpan setoran.',
            'Pratinjau berlaku 30 menit.',
        ])->assertDontSee(['Unduh templat CSV', 'Jenis simpanan untuk impor']);
    }

    public function test_usipa_unit_head_navigation_marks_the_current_module(): void
    {
        $this->actingAs($this->loanUnitHead());
        $modules = ['/admin/pinjaman', '/admin/simpanan', '/admin/pengajuan-tarik'];

        foreach ([...$modules, '/admin/simpanan/impor'] as $page) {
            $response = $this->get($page)->assertOk();
            $current = $page === '/admin/simpanan/impor' ? '/admin/simpanan' : $page;

            foreach ($modules as $module) {
                $href = preg_quote(url($module), '~');
                $response->assertSeeHtml('href="'.url($module).'"');
                $activeLink = '~<a\b(?=[^>]*\bhref="'.$href.'")(?=[^>]*\baria-current="page")(?=[^>]*\bfi-color-primary\b)[^>]*>~';
                if ($module === $current) {
                    $this->assertMatchesRegularExpression($activeLink, $response->getContent());
                } else {
                    $this->assertDoesNotMatchRegularExpression($activeLink, $response->getContent());
                }
            }
        }
    }

    public function test_savings_import_is_restricted_to_the_active_usipa_unit_head(): void
    {
        $admin = auth()->user();
        $transaction = $this->recordAsUsipa();
        $kanit = $this->loanUnitHead();
        $disabled = $this->loanUnitHead();
        $disabled->forceFill(['loan_officer_disabled_at' => now()])->save();

        Livewire::test(ListSimpananTransaksis::class)->assertCanSeeTableRecords([$transaction])
            ->assertActionHidden('importSavings')->assertActionHidden('record')
            ->mountAction('record')->assertActionNotMounted('record');
        $this->actingAs($kanit)->get('/admin/pinjaman')->assertOk()
            ->assertSeeHtml('href="'.url('/admin/simpanan').'"')
            ->assertSeeHtml('href="'.url('/admin/pengajuan-tarik').'"');
        Livewire::test(ListSimpananTransaksis::class)->assertCanSeeTableRecords([$transaction])
            ->assertActionVisible('importSavings')->assertActionVisible('record')
            ->assertTableActionVisible('correct', $transaction)->assertTableActionHidden('editNote', $transaction);

        $file = UploadedFile::fake()->createWithContent('setoran.csv', "nip,jenis,jumlah,tanggal,keterangan\n{$this->member->user->nip},wajib,5000,2025-02-01,Gaji\n");
        $token = $this->uploadSavings($file)->get('previewToken');
        $importer = app(SavingsCsvImporter::class);
        foreach ([$admin, $this->loanUnitHead('toko'), $this->loanUnitHead('usipa_khusus'), $disabled, $this->member->user] as $actor) {
            $this->actingAs($actor)->get('/admin/simpanan/impor')->assertForbidden();
            try {
                $importer->confirm($token);
                $this->fail('Akun tanpa izin tidak boleh mengonfirmasi impor.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }

        $this->assertDatabaseCount('simpanan_transaksis', 1);
        $this->actingAs($kanit);
        $this->assertSame(1, $importer->confirm($token)['created']);
    }

    public function test_legacy_workbook_detects_pokok_and_wajib_and_ignores_other_sheets(): void
    {
        $this->actingAs($this->loanUnitHead());
        $member = Anggota::factory()->create();
        $file = tempnam(sys_get_temp_dir(), 'savings-');
        $writer = new Writer;
        $writer->openToFile($file);
        $writer->getCurrentSheet()->setName('simpanan_wajib_2024');
        $writer->addRow(Row::fromValues(['nrp_nip', ...array_map('strtoupper', SavingsCsvImporter::MONTH_COLUMNS)]));
        $writer->addRow(Row::fromValues([$member->user->nip, 0, 100000]));
        $writer->addNewSheetAndMakeItCurrent()->setName('simpanan_pokok');
        $writer->addRow(Row::fromValues(['nrp_nip', 'tanggal', 'jumlah']));
        $writer->addRow(Row::fromValues([$member->user->nip, '2024-01-01', 50000]));
        $writer->addNewSheetAndMakeItCurrent()->setName('simpanan_sukarela_2024');
        $writer->addRow(Row::fromValues([$member->user->nip, 999999]));
        $writer->close();

        try {
            $page = Livewire::test(ImportSimpanan::class)
                ->set('data.csv', UploadedFile::fake()->createWithContent('simpanan.xlsx', file_get_contents($file)))
                ->call('preview')->assertHasNoErrors()->assertSee('2024-02-29');
            $this->assertSame(0, $member->simpananTransaksis()->count());

            $page->call('confirmImport');
            $transactions = $member->simpananTransaksis()->get()->keyBy('jenis');
            $this->assertSame(['pokok', 'wajib'], $transactions->keys()->sort()->values()->all());
            $this->assertSame('2024-02-29', $transactions['wajib']->tanggal->toDateString());
            $this->assertSame(100000, $transactions['wajib']->nominal);
            $this->assertSame('2024-01-01', $transactions['pokok']->tanggal->toDateString());
            $this->assertSame(50000, $transactions['pokok']->nominal);
        } finally {
            unlink($file);
        }
    }

    public function test_savings_import_can_be_cancelled_without_saving_any_rows(): void
    {
        $page = $this->uploadSavings(UploadedFile::fake()->createWithContent(
            'setoran.csv',
            "nip,jenis,jumlah,tanggal,keterangan\n".$this->member->user->nip.",wajib,5000,2025-02-01,Gaji\n",
        ));
        $token = $page->get('previewToken');
        $this->assertSame(0, SimpananTransaksi::count());

        $page->call('cancelImport')->assertSet('previewToken', null);

        $this->assertSame(0, SimpananTransaksi::count());
        $this->assertNull(app(SavingsCsvImporter::class)->pendingPreview($token));
    }

    public function test_standard_excel_template_accepts_more_than_one_savings_type(): void
    {
        $this->actingAs($this->loanUnitHead());
        $this->get(route('admin.simpanan.template', ['format' => 'xlsx']))->assertDownload('templat-setoran.xlsx');
        $member = Anggota::factory()->create();
        $file = tempnam(sys_get_temp_dir(), 'savings-xlsx-');
        $writer = new Writer;
        $writer->openToFile($file);
        $writer->getCurrentSheet()->setName('setoran');
        $writer->addRow(Row::fromValues(['nip', 'jenis', 'jumlah', 'tanggal', 'keterangan']));
        $writer->addRow(Row::fromValues([$member->user->nip, 'sukarela', 100000, '2024-03-31']));
        $writer->addRow(Row::fromValues([$member->user->nip, 'wajib', 35000, '2024-02-29']));
        $writer->addRow(Row::fromValues([$member->user->nip, SimpananTransaksi::SUKARELA_NABUNG, 50000, '2024-03-31']));
        $writer->close();

        try {
            Livewire::test(ImportSimpanan::class)
                ->set('data.csv', UploadedFile::fake()->createWithContent('simpanan.xlsx', file_get_contents($file)))
                ->call('preview')->assertHasNoErrors()
                ->assertSeeHtml('>Sukarela</td>')->assertSeeHtml('>Wajib</td>')->assertSeeHtml('>Nabung</td>')
                ->call('confirmImport');

            $transactions = $member->simpananTransaksis()->get();
            $this->assertCount(3, $transactions);
            $this->assertSame([
                'sukarela' => 100000,
                SimpananTransaksi::SUKARELA_NABUNG => 50000,
                'wajib' => 35000,
            ], $transactions->pluck('nominal', 'jenis')->sortKeys()->all());
        } finally {
            unlink($file);
        }
    }

    public function test_savings_import_preview_expires_after_thirty_minutes(): void
    {
        $page = $this->uploadSavings(UploadedFile::fake()->createWithContent(
            'setoran.csv',
            "nip,jenis,jumlah,tanggal,keterangan\n".$this->member->user->nip.",wajib,5000,2025-02-01,Gaji\n",
        ));
        $token = $page->get('previewToken');
        $this->travel(31)->minutes();

        $this->assertNull(app(SavingsCsvImporter::class)->pendingPreview($token));
        $this->assertSame(0, SimpananTransaksi::count());
    }

    public function test_record_action_filters_and_readonly_relation(): void
    {
        $admin = auth()->user();
        $this->actingAs($this->loanUnitHead());
        Livewire::test(ListSimpananTransaksis::class)->callAction('record', $this->input())->assertHasNoActionErrors();
        Livewire::test(ListSimpananTransaksis::class)->callAction('record', $this->input(['tipe' => 'tarik', 'nominal' => 10001]))->assertHasActionErrors(['nominal']);
        $row = SimpananTransaksi::firstOrFail();
        Livewire::test(ListSimpananTransaksis::class)->set('activeTab', 'setor')->filterTable('jenis', 'sukarela')->searchTable($this->member->user->nip)->assertCanSeeTableRecords([$row]);
        Livewire::test(ListSimpananTransaksis::class)->set('activeTab', 'tarik')->assertCanNotSeeTableRecords([$row]);
        $this->actingAs($admin);
        Livewire::test(SimpananTransaksisRelationManager::class, ['ownerRecord' => $this->member, 'pageClass' => ViewAnggota::class])->assertCanSeeTableRecords([$row])->assertTableActionDoesNotExist('edit')->assertTableActionDoesNotExist('delete');
        $this->get(route('admin.simpanan.template'))->assertDownload('templat-setoran.csv');
        $file = UploadedFile::fake()->createWithContent('setoran.csv', 'nip,jenis,jumlah,tanggal,keterangan'."\n".$this->member->user->nip.',wajib,10,2025-02-02,Gaji');
        $component = $this->uploadSavings($file);
        $this->assertSame(0, SimpananTransaksi::where('nominal', 10)->count());
        $component->call('confirmImport');
        $this->assertDatabaseHas('simpanan_transaksis', ['anggota_id' => $this->member->id, 'nominal' => 10]);
    }

    public function test_manual_recording_and_correction_reject_admin_and_heads_outside_active_usipa(): void
    {
        $transaction = $this->recordAsUsipa();
        $disabled = $this->loanUnitHead();
        $disabled->forceFill(['loan_officer_disabled_at' => now()])->save();

        foreach ([auth()->user(), $this->loanUnitHead('toko'), $this->loanUnitHead('usipa_khusus'), $disabled] as $actor) {
            $this->actingAs($actor);

            try {
                app(AdminSavings::class)->record($this->input());
                $this->fail('Pencatatan transaksi harus ditolak.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }

            try {
                app(AdminSavings::class)->correct($transaction, 'Koreksi pengujian');
                $this->fail('Koreksi transaksi harus ditolak.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }

        $this->assertDatabaseCount('simpanan_transaksis', 1);
    }

    private function uploadSavings(UploadedFile $file)
    {
        if (! auth()->user()?->isSavingsUnitHead()) {
            $this->actingAs($this->loanUnitHead());
        }

        return Livewire::test(ImportSimpanan::class)
            ->set('data.csv', $file)
            ->call('preview')
            ->assertHasNoErrors();
    }

    public function test_transaction_table_year_type_and_member_filters_combine_with_tabs(): void
    {
        $this->member->update(['nama' => 'Anggota Filter Satu']);
        $this->member->user->update(['nip' => 'FILTER-NIP-001']);
        $second = Anggota::factory()->create(['nama' => 'Anggota Filter Kedua']);
        $second->user->update(['nip' => 'FILTER-NIP-002']);

        $rows = [];
        foreach ([
            [$this->member, 'wajib', 'setor', 1000, '2025-12-10'],
            [$this->member, 'sukarela', 'tarik', 200, '2026-01-15'],
            [$second, 'wajib', 'setor', 1500, '2026-02-15'],
            [$second, 'wajib', 'setor', 900, '2024-12-10'],
        ] as [$member, $kind, $direction, $amount, $date]) {
            $rows[] = $member->simpananTransaksis()->create([
                'jenis' => $kind, 'tipe' => $direction, 'nominal' => $amount,
                'tanggal' => $date, 'sumber' => 'manual',
            ]);
        }

        $table = Livewire::test(ListSimpananTransaksis::class)->set('activeTab', 'semua');
        $table->assertTableFilterExists('tahun')->assertTableFilterExists('jenis')->assertTableFilterExists('anggota');

        $table->filterTable('tahun', '2025')
            ->assertCanSeeTableRecords([$rows[0]])
            ->assertCanNotSeeTableRecords([$rows[1], $rows[2], $rows[3]]);

        $table->resetTableFilters()->filterTable('jenis', 'wajib')
            ->assertCanSeeTableRecords([$rows[0], $rows[2], $rows[3]])
            ->assertCanNotSeeTableRecords([$rows[1]]);

        $table->resetTableFilters()->filterTable('anggota', ['anggota_id' => $this->member->id])
            ->assertCanSeeTableRecords([$rows[0], $rows[1]])
            ->assertCanNotSeeTableRecords([$rows[2], $rows[3]]);

        $table->resetTableFilters()->set('activeTab', 'setor')
            ->filterTable('tahun', '2026')
            ->filterTable('jenis', 'wajib')
            ->filterTable('anggota', ['anggota_id' => $second->id])
            ->assertCanSeeTableRecords([$rows[2]])
            ->assertCanNotSeeTableRecords([$rows[0], $rows[1], $rows[3]]);

        $table->resetTableFilters()->set('activeTab', 'tarik')
            ->filterTable('tahun', '2026')
            ->filterTable('anggota', ['anggota_id' => $this->member->id])
            ->assertCanSeeTableRecords([$rows[1]])
            ->assertCanNotSeeTableRecords([$rows[0], $rows[2], $rows[3]]);

        Livewire::test(ListSimpananTransaksis::class)
            ->set('activeTab', 'setor')
            ->searchTable('Anggota Filter Kedua')
            ->filterTable('tahun', '2026')
            ->assertCanSeeTableRecords([$rows[2]])
            ->assertCanNotSeeTableRecords([$rows[0], $rows[1], $rows[3]]);
    }
}
