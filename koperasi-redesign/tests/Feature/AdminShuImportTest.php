<?php

namespace Tests\Feature;

use App\Filament\Resources\ShuPeriodes\Pages\ImportShuAnggota;
use App\Filament\Resources\ShuPeriodes\Pages\ListShuPeriodes;
use App\Http\Controllers\AdminShuTemplateController;
use App\MemberOverview;
use App\Models\Anggota;
use App\Models\ShuAnggota;
use App\Models\ShuPeriode;
use App\Models\User;
use App\ShuCsvImporter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class AdminShuImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_template_has_exact_locked_headers_and_an_ignored_example_row(): void
    {
        $this->get(route('admin.shu.template'))->assertDownload('template-impor-shu-anggota.csv');
        $response = app(AdminShuTemplateController::class)();
        ob_start();
        ($response->getCallback())();
        $csv = ob_get_clean();
        $lines = explode("\n", trim($csv));

        $this->assertSame(implode(',', ShuCsvImporter::HEADERS), trim($lines[0], "\xEF\xBB\xBF\r"));
        $this->assertStringStartsWith('CONTOH,2030,', $lines[1]);
        $this->assertStringEndsWith(',13823', $lines[1]);
    }

    public function test_main_shu_page_prioritizes_member_results_and_templates_are_on_the_import_page(): void
    {
        $response = $this->get('/admin/shu')->assertOk()
            ->assertSee('SHU per Anggota')
            ->assertSee('Impor SHU per Anggota')
            ->assertDontSee('Unduh templat')
            ->assertDontSee('Buat periode simulasi')
            ->assertDontSee('Simulasi (opsional)');
        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, 'Impor SHU per Anggota'));
        $this->get('/admin/shu/impor')->assertOk()
            ->assertSee(['Unduh template', route('admin.shu.template', ['format' => 'xlsx'])])
            ->assertDontSee('Unduh templat CSV');
    }

    public function test_cooperative_workbook_maps_shu_columns_and_preserves_a_text_nip(): void
    {
        $nip = '000000000000000123';
        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['nip' => $nip])->id]);
        $nrp = '000123/pAb';
        $memberWithNrp = Anggota::factory()->create(['nomor_anggota' => $nrp]);
        $this->get(route('admin.shu.template', ['format' => 'xlsx']))->assertDownload('templat-shu-koperasi.xlsx');
        $file = tempnam(sys_get_temp_dir(), 'shu-');
        $writer = new Writer;
        $writer->openToFile($file);
        $writer->getCurrentSheet()->setName('m_anggota');
        $writer->addRow(Row::fromValues(['NAMA', 'NO_ANGG']));
        $writer->addNewSheetAndMakeItCurrent()->setName('t_shu_2030');
        $writer->addRow(Row::fromValues(['NO', ...array_keys(ShuCsvImporter::COOPERATIVE_COLUMNS)]));
        $values = array_combine(ShuCsvImporter::HEADERS, $this->row($nip, 2030, 13723));
        $values['jasa_sipa_angg'] = $values['shu_jasa_sipa_angg'] = '';
        $writer->addRow(Row::fromValues([1, ...array_map(fn (string $key): mixed => $values[$key], ShuCsvImporter::COOPERATIVE_COLUMNS)]));
        $nrpValues = array_replace($values, ['nip' => $nrp]);
        $writer->addRow(Row::fromValues([2, ...array_map(fn (string $key): mixed => $nrpValues[$key], ShuCsvImporter::COOPERATIVE_COLUMNS)]));
        $writer->close();

        try {
            $page = Livewire::test(ImportShuAnggota::class)
                ->set('data.csv', UploadedFile::fake()->createWithContent('shu.xlsx', file_get_contents($file)))
                ->call('preview')->assertHasNoErrors()->assertSee($nip)->assertSee($nrp);
            $this->assertSame(0, ShuAnggota::count());

            $page->call('confirmImport');
            $this->assertSame(13723, (int) ShuAnggota::where('anggota_id', $member->id)->sum('shu'));
            $this->assertSame(13723, (int) ShuAnggota::where('anggota_id', $memberWithNrp->id)->sum('shu'));
        } finally {
            unlink($file);
        }
    }

    public function test_preview_does_not_save_and_confirm_is_single_use_and_updates_existing_member(): void
    {
        $member = Anggota::factory()->create([
            'nama' => 'Anggota Uji SHU',
            'user_id' => User::factory()->create(['nip' => '00123045', 'must_change_password' => false])->id,
        ]);
        $csv = $this->csv([$this->row('00123045', 2030, 13813)]);
        $page = $this->upload($csv)->assertSee('Baris baru:')->assertSee('Anggota Uji SHU');
        $this->assertSame(0, ShuAnggota::count());

        $page->call('confirmImport');
        $period = ShuPeriode::where('tahun', 2030)->firstOrFail();
        $this->assertSame(13813, $period->shu_bersih);
        $this->assertSame(-10, (int) $period->shuAnggotas()->where('kode_komponen', 'impor_selisih')->value('shu'));
        $this->assertSame(13813, (int) $period->shuAnggotas()->sum('shu'));

        $page->call('confirmImport');
        $this->assertSame(7, $period->shuAnggotas()->count());
        $this->assertSame(13813, $period->shu_bersih);

        $updated = $this->upload($this->csv([$this->row('00123045', 2030, 13833)]));
        $updated->assertSee('Akan diperbarui:');
        $updated->call('confirmImport');
        $period->refresh();
        $this->assertSame(13833, $period->shu_bersih);
        $this->assertSame(10, (int) $period->shuAnggotas()->where('kode_komponen', 'impor_selisih')->value('shu'));
        $this->assertSame(7, $period->shuAnggotas()->count());
        $this->get('/admin/shu')->assertOk()->assertSee('Anggota Uji SHU')->assertSee('Impor');
        Livewire::test(ListShuPeriodes::class)
            ->assertTableActionVisible('establish', $period)
            ->callTableAction('establish', $period)
            ->assertHasNoTableActionErrors();
        $this->assertSame(13833, app(MemberOverview::class)->shuDetail($member, 2030)['total']);
    }

    public function test_cancel_and_invalid_rows_do_not_prevent_valid_rows_from_being_confirmed(): void
    {
        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['nip' => 'NIP-VALID', 'must_change_password' => false])->id]);
        $page = $this->upload($this->csv([
            $this->row('NIP-VALID', 2031, 13823),
            $this->row('NIP-TIDAK-ADA', 2031, 13823),
            $this->row('NIP-VALID', 2032, 13834),
            $this->row('CONTOH', 2031, 13823),
        ]))->assertSee('Baris baru:')->assertSee('NIP tidak terdaftar')->assertSee('toleransi maksimal');
        $this->assertSame(0, ShuAnggota::count());
        $page->call('confirmImport');
        $this->assertSame(6, ShuAnggota::where('anggota_id', $member->id)->count());
        $this->assertDatabaseMissing('shu_periodes', ['tahun' => 2032]);

        $cancelled = $this->upload($this->csv([$this->row('NIP-VALID', 2033, 13823)]));
        $cancelled->call('cancelImport');
        $this->assertDatabaseMissing('shu_periodes', ['tahun' => 2033]);
        $this->assertSame(6, ShuAnggota::count());
    }

    public function test_imported_shu_is_hidden_until_established_and_locked_years_are_rejected(): void
    {
        $admin = auth()->user();
        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['nip' => 'SHU-LOCK-1', 'must_change_password' => false])->id]);
        $page = $this->upload($this->csv([$this->row('SHU-LOCK-1', 2034, 13823)]));
        $page->call('confirmImport');
        $period = ShuPeriode::where('tahun', 2034)->firstOrFail();
        Livewire::test(ListShuPeriodes::class)->assertTableActionVisible('establish', $period);

        $this->actingAs($member->user)->get('/anggota/shu/2034')->assertNotFound();
        $this->actingAs($admin);
        Livewire::test(ListShuPeriodes::class)->callTableAction('establish', $period)->assertHasNoTableActionErrors();
        $this->actingAs($member->user)->get('/anggota/shu/2034')->assertOk()->assertViewHas('totalRows', fn (array $rows): bool => $rows[0]['shu'] === 13823);

        $this->actingAs(User::where('role', 'admin')->first());
        $locked = $this->upload($this->csv([$this->row('SHU-LOCK-1', 2034, 13823)]));
        $locked->assertSee('sudah Ditetapkan dan terkunci')->assertSee('Baris salah:');
        $this->assertSame(6, $period->refresh()->shuAnggotas()->count());
    }

    public function test_member_table_paginates_in_indonesian_and_keeps_filters_when_navigating(): void
    {
        $rows = [];
        $members = [];

        for ($index = 1; $index <= 26; $index++) {
            $nip = sprintf('PAGE-%02d', $index);
            $members[] = Anggota::factory()->create([
                'nama' => sprintf('Anggota Paginasi %02d', $index),
                'user_id' => User::factory()->create(['nip' => $nip, 'must_change_password' => false])->id,
            ]);
            $rows[] = $this->row($nip, 2035, 13823);
        }

        $this->upload($this->csv($rows))->call('confirmImport');
        $period = ShuPeriode::where('tahun', 2035)->firstOrFail();

        Livewire::test(ListShuPeriodes::class)
            ->assertSee('Menampilkan 1-25 dari 26 data')
            ->assertSee('Sebelumnya')
            ->assertSee('Berikutnya')
            ->assertSee('aria-current="page"', false)
            ->set('filterYear', '2035')
            ->call('gotoPage', 2, 'shu_page')
            ->assertSet('filterYear', '2035')
            ->assertSet('paginators.shu_page', 2)
            ->assertSee('Menampilkan 26-26 dari 26 data')
            ->assertSee('<td class="px-3 py-2">Anggota Paginasi 26</td>', false)
            ->assertDontSee('<td class="px-3 py-2">Anggota Paginasi 01</td>', false)
            ->set('filterMember', (string) $members[25]->id)
            ->assertSet('paginators.shu_page', 1)
            ->assertSee('Menampilkan 1-1 dari 1 data')
            ->assertSee('<td class="px-3 py-2">Anggota Paginasi 26</td>', false)
            ->assertDontSee('<td class="px-3 py-2">Anggota Paginasi 01</td>', false)
            ->assertSeeHtml('aria-controls="shu-detail-'.$period->id.'-'.$members[25]->id.'"')
            ->assertSeeHtml('data-fi-modal-id="shu-detail-'.$period->id.'-'.$members[25]->id.'"')
            ->assertSee('Detail SHU 2035')
            ->assertDontSee('Lihat rincian');
    }

    private function upload(string $csv)
    {
        return Livewire::test(ImportShuAnggota::class)
            ->set('data.csv', UploadedFile::fake()->createWithContent('shu.csv', $csv))
            ->call('preview')
            ->assertHasNoErrors();
    }

    private function row(string $nip, int $year, int $total): array
    {
        return [
            $nip, $year, 100000, 250000, 12345, 50000, 678, 10000, 500,
            2000, 100, 1000, 50, 150, $total,
        ];
    }

    private function csv(array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, ShuCsvImporter::HEADERS, ',', '"', '');
        fputcsv($stream, ['CONTOH', 2030, 100000, 250000, 12345, 50000, 678, 10000, 500, 2000, 100, 1000, 50, 150, 13823], ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, $row, ',', '"', '');
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return $content;
    }
}
