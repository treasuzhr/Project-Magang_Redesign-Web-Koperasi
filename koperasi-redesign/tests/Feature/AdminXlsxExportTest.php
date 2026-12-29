<?php

namespace Tests\Feature;

use App\Filament\Resources\Anggotas\Pages\ListAnggotas;
use App\Filament\Resources\Pesanans\Pages\ListPesanans;
use App\Filament\Resources\Pinjamans\Pages\ListPinjamans;
use App\Filament\Resources\ShuPeriodes\Pages\ImportShuAnggota;
use App\Filament\Resources\ShuPeriodes\Pages\ListShuPeriodes;
use App\Filament\Resources\SimpananTransaksis\Pages\ListSimpananTransaksis;
use App\Models\Anggota;
use App\Models\PinjamanJenis;
use App\Models\ShuAnggota;
use App\Models\ShuPeriode;
use App\Models\SimpananTransaksi;
use App\Models\User;
use App\ShuCsvImporter;
use DateTimeInterface;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;
use ZipArchive;

class AdminXlsxExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_exports_are_admin_only_and_download_as_xlsx_with_date_in_filename(): void
    {
        $routes = [
            'admin.export.anggota' => 'anggota-'.now()->format('Y-m-d').'.xlsx',
            'admin.export.simpanan' => 'transaksi-simpanan-'.now()->format('Y-m-d').'.xlsx',
            'admin.export.shu' => 'shu-per-anggota-'.now()->format('Y-m-d').'.xlsx',
            'admin.export.pesanan' => 'pesanan-'.now()->format('Y-m-d').'.xlsx',
            'admin.export.pinjaman' => 'pinjaman-'.now()->format('Y-m-d').'.xlsx',
        ];

        foreach ($routes as $route => $filename) {
            $this->get(route($route))->assertRedirect('/login');
        }

        $member = $this->member('EXPORT-AUTH-1');
        $this->actingAs($member->user);
        foreach ($routes as $route => $filename) {
            $this->get(route($route))->assertForbidden();
        }

        $this->actingAs(User::factory()->create(['role' => 'admin', 'must_change_password' => false]));
        foreach ($routes as $route => $filename) {
            $this->get(route($route))->assertDownload($filename)
                ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        }
    }

    public function test_member_export_contains_general_data_but_no_password_or_session_fields(): void
    {
        $this->admin();
        $member = $this->member('EXPORT-001', ['nama' => 'Anggota Uji Ekspor', 'nomor_anggota' => 'DEMO-100001']);
        $rows = $this->exportRows('anggota');

        $this->assertSame(
            ['nip', 'nama', 'nomor_anggota', 'pangkat_golongan', 'jabatan', 'tanggal_masuk', 'tanggal_keluar', 'status'],
            $rows[0],
        );
        $this->assertSame('EXPORT-001', $rows[1][0]);
        $this->assertSame($member->nama, $rows[1][1]);
        $this->assertStringNotContainsString('password', strtolower(json_encode($rows)));
        $this->assertStringNotContainsString('remember_token', strtolower(json_encode($rows)));
    }

    public function test_export_choices_keep_member_filters_and_escape_output(): void
    {
        $this->admin();
        $this->member('UJI-EKSPOR-1', ['nama' => '=Uji <b>Ekspor</b>']);
        $this->member('UJI-LAIN', ['nama' => 'Anggota lain']);
        $filters = ['search' => 'UJI-EKSPOR'];
        Livewire::test(ListAnggotas::class)->searchTable('UJI-EKSPOR')
            ->assertActionHasUrl('exportCsv', route('admin.export.anggota', ['format' => 'csv'] + $filters))
            ->assertActionHasUrl('exportPrint', route('admin.export.anggota', ['format' => 'print'] + $filters));

        $csv = $this->get(route('admin.export.anggota', ['format' => 'csv'] + $filters))
            ->assertDownload('anggota-'.now()->format('Y-m-d').'.csv')->streamedContent();
        $this->assertStringContainsString("'=Uji <b>Ekspor</b>", $csv);
        $this->assertStringNotContainsString('UJI-LAIN', $csv);

        $html = $this->get(route('admin.export.anggota', ['format' => 'print'] + $filters))
            ->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8')->streamedContent();
        $this->assertStringContainsString('Cetak / Simpan PDF', $html);
        $this->assertStringContainsString('=Uji &lt;b&gt;Ekspor&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('UJI-LAIN', $html);
    }

    public function test_workbook_formats_headers_widths_and_dates_and_keeps_text_literal(): void
    {
        $this->admin();
        $name = '=SUM(1,2)';
        $this->member('0001234567', ['nama' => $name, 'tanggal_masuk' => '2025-01-03']);

        $rows = $this->exportRows('anggota', checkStyles: true);

        $this->assertSame('0001234567', $rows[1][0]);
        $this->assertSame($name, $rows[1][1]);
        $this->assertInstanceOf(DateTimeInterface::class, $rows[1][5]);
        $this->assertSame('2025-01-03', $rows[1][5]->format('Y-m-d'));
    }

    public function test_savings_export_uses_active_filters_and_includes_corrections_as_report_rows(): void
    {
        $this->admin();
        $member = $this->member('EXPORT-SIMP-1');
        $other = $this->member('EXPORT-SIMP-2');
        $matching = SimpananTransaksi::create([
            'anggota_id' => $member->id, 'jenis' => 'wajib', 'tipe' => 'setor', 'nominal' => 5000,
            'tanggal' => '2025-01-03', 'sumber' => 'manual', 'keterangan' => 'Setoran fiktif',
        ]);
        SimpananTransaksi::create([
            'anggota_id' => $other->id, 'jenis' => 'wajib', 'tipe' => 'setor', 'nominal' => 6000,
            'tanggal' => '2025-01-04', 'sumber' => 'manual', 'keterangan' => 'Anggota lain',
        ]);
        SimpananTransaksi::create([
            'anggota_id' => $member->id, 'jenis' => 'sukarela', 'tipe' => 'tarik', 'nominal' => 1000,
            'tanggal' => '2024-01-03', 'sumber' => 'manual', 'keterangan' => 'Tahun lain',
        ]);
        SimpananTransaksi::create([
            'anggota_id' => $member->id, 'jenis' => 'wajib', 'tipe' => 'tarik', 'nominal' => 5000,
            'tanggal' => '2025-01-03', 'sumber' => 'manual', 'koreksi_dari_id' => $matching->id,
            'keterangan' => 'Pembalik fiktif',
        ]);

        $table = Livewire::test(ListSimpananTransaksis::class)
            ->set('activeTab', 'semua')
            ->filterTable('tahun', '2025')
            ->filterTable('jenis', 'wajib')
            ->filterTable('anggota', ['anggota_id' => $member->id]);
        $table->assertActionHasUrl('export', route('admin.export.simpanan', [
            'tahun' => '2025',
            'jenis' => 'wajib',
            'anggota_id' => $member->id,
        ]));

        $rows = $this->exportRows('simpanan', [
            'tahun' => 2025,
            'jenis' => 'wajib',
            'anggota_id' => $member->id,
        ]);
        $this->assertSame(['nip', 'nama', 'jenis', 'tipe', 'jumlah', 'tanggal', 'keterangan'], $rows[0]);
        $this->assertCount(3, $rows);
        $this->assertSame('EXPORT-SIMP-1', $rows[1][0]);
        $this->assertSame('setor', $rows[1][3]);
        $this->assertSame('koreksi', $rows[2][3]);
        $this->assertInstanceOf(DateTimeInterface::class, $rows[1][5]);
        $this->assertSame('2025-01-03', $rows[1][5]->format('Y-m-d'));
        $this->assertStringNotContainsString('Anggota lain', json_encode($rows));
        $this->assertStringNotContainsString('Tahun lain', json_encode($rows));
    }

    public function test_shu_export_matches_import_header_keeps_filters_and_round_trips(): void
    {
        $this->admin();
        $member = $this->member('EXPORT-SHU-1');
        $otherMember = $this->member('EXPORT-SHU-2');
        $this->importShu($member->user->nip, 2037, 13833);
        $this->importShu($otherMember->user->nip, 2037, 13823);
        $period = ShuPeriode::where('tahun', 2037)->firstOrFail();

        Livewire::test(ListShuPeriodes::class)
            ->set('filterYear', '2037')
            ->set('filterMember', (string) $member->id)
            ->assertActionHasUrl('export', route('admin.export.shu', [
                'shu_tahun' => '2037',
                'shu_anggota' => $member->id,
            ]));

        $rows = $this->exportRows('shu', ['shu_tahun' => 2037, 'shu_anggota' => $member->id]);
        $this->assertSame(ShuCsvImporter::HEADERS, $rows[0]);
        $this->assertCount(2, $rows);
        $this->assertSame('EXPORT-SHU-1', $rows[1][0]);
        $this->assertSame(2037, $rows[1][1]);
        $this->assertSame(13833, $rows[1][14]);

        $stream = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($stream, $row, ',', '"', '');
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        Livewire::test(ImportShuAnggota::class)
            ->set('data.csv', UploadedFile::fake()->createWithContent('export-shu.csv', $csv))
            ->call('preview')
            ->assertHasNoErrors()
            ->assertSee('Akan diperbarui:')
            ->call('confirmImport');

        $this->assertSame(7, ShuAnggota::where('shu_periode_id', $period->id)->where('anggota_id', $member->id)->count());
        $this->assertSame(27656, $period->refresh()->shu_bersih);
    }

    public function test_order_export_contains_number_member_date_items_and_status(): void
    {
        $this->admin();
        $member = $this->member('EXPORT-ORDER-1');
        $order = $member->pesanans()->create([
            'kode' => 'ORD-EXPORT-1', 'status' => 'baru', 'total' => 14000, 'tanggal' => '2025-03-04 10:30:00',
        ]);
        $order->items()->create(['nama' => 'Barang Fiktif', 'harga' => 7000, 'qty' => 2, 'subtotal' => 14000]);

        Livewire::test(ListPesanans::class)->set('activeTab', 'semua')
            ->assertActionHasUrl('export', route('admin.export.pesanan'));

        $member->pesanans()->create([
            'kode' => 'ORD-EXPORT-LUAR', 'status' => 'baru', 'total' => 1000, 'tanggal' => '2025-03-04 17:00:00',
        ]);

        $rows = $this->exportRows('pesanan', ['status' => 'baru', 'dari' => '2025-03-04', 'sampai' => '2025-03-04']);
        $this->assertCount(2, $rows);
        $this->assertSame(['nomor', 'anggota', 'tanggal', 'item', 'status'], $rows[0]);
        $this->assertInstanceOf(DateTimeInterface::class, $rows[1][2]);
        $rows[1][2] = $rows[1][2]->format('Y-m-d H:i:s');
        $this->assertSame(['ORD-EXPORT-1', $member->nama, '2025-03-04 10:30:00', 'Barang Fiktif x 2', 'baru'], $rows[1]);
    }

    public function test_loan_export_matches_list_filters_in_all_formats(): void
    {
        $this->admin();
        $member = $this->member('REKAP-123', ['nama' => 'Anggota Uji']);
        $other = $this->member('REKAP-456', ['nama' => 'Anggota Kedua']);
        $type = PinjamanJenis::create(['kode' => 'usipa', 'nama' => 'USP', 'bunga_persen_per_bulan' => 1, 'plafon_maks' => 15000000, 'tenor_maks' => 10]);
        $otherType = PinjamanJenis::create(['kode' => 'toko', 'nama' => 'Toko', 'bunga_persen_per_bulan' => 2, 'plafon_maks' => 10000000, 'tenor_maks' => 12]);
        $data = [
            'pinjaman_jenis_id' => $type->id, 'jumlah' => 1000000, 'tenor_bulan' => 10,
            'bunga_persen_per_bulan' => 1, 'metode_bayar' => 'potong_gaji', 'status' => 'berjalan',
            'tanggal_pengajuan' => '2026-05-10', 'tanggal_pencairan' => '2026-05-12',
            'catatan_admin' => 'catatan-khusus-uji', 'dokumen_akad_path' => 'akad-uji.docx',
        ];
        $expected = $member->pinjamans()->create(['kode' => 'PIN-AKTIF'] + $data);
        $awaitingSalary = $member->pinjamans()->create(['kode' => 'PIN-VALIDASI', 'status' => 'diajukan'] + $data);
        $awaitingSalary->forceFill(['berkas_diperiksa_pada' => now()])->save();
        $member->pinjamans()->create(['kode' => 'PIN-BERKAS', 'status' => 'diajukan'] + $data);
        $member->pinjamans()->create(['kode' => 'PIN-SELESAI', 'status' => 'lunas'] + $data);
        $member->pinjamans()->create(['kode' => 'PIN-LUAR-TANGGAL', 'tanggal_pengajuan' => '2026-04-30'] + $data);
        $member->pinjamans()->create(['kode' => 'PIN-TOKO', 'pinjaman_jenis_id' => $otherType->id] + $data);
        $other->pinjamans()->create(['kode' => 'PIN-LUAR-CARI'] + $data);

        $range = ['dari' => '2026-05-01', 'sampai' => '2026-05-31'];
        $filters = ['status' => 'berjalan', 'jenis' => $type->id] + $range + ['search' => 'PIN REKAP-123'];
        Livewire::test(ListPinjamans::class)->set('activeTab', 'berjalan')
            ->filterTable('tanggal_pengajuan', $range)->filterTable('pinjaman_jenis_id', (string) $type->id)
            ->searchTable('PIN REKAP-123')->assertCanSeeTableRecords([$expected])
            ->assertActionHasUrl('export', route('admin.export.pinjaman', $filters));

        $rows = $this->exportRows('pinjaman', $filters);
        $this->assertCount(2, $rows);
        $this->assertSame(['kode', 'anggota', 'jenis', 'jumlah', 'tenor_bulan', 'status', 'tanggal_pengajuan', 'tanggal_pencairan'], $rows[0]);
        $this->assertSame(['PIN-AKTIF', 'Anggota Uji', 'Unit Simpan Pinjam Anggota', 1000000, 10, 'Berjalan'], array_slice($rows[1], 0, 6));
        $this->assertSame('2026-05-10', $rows[1][6]->format('Y-m-d'));
        $this->assertSame('2026-05-12', $rows[1][7]->format('Y-m-d'));

        $stageFilters = ['dalam_proses' => 1, 'tahap' => 'juru_bayar'];
        Livewire::test(ListPinjamans::class)->filterTable('status', 'juru_bayar')
            ->assertCanSeeTableRecords([$awaitingSalary])->assertCanNotSeeTableRecords([$expected])
            ->assertActionHasUrl('export', route('admin.export.pinjaman', $stageFilters));
        $stageRows = $this->exportRows('pinjaman', $stageFilters);
        $this->assertCount(2, $stageRows);
        $this->assertSame('PIN-VALIDASI', $stageRows[1][0]);

        foreach (['csv', 'print'] as $format) {
            $report = $this->get(route('admin.export.pinjaman', $filters + ['format' => $format]))->assertOk()->streamedContent();
            $this->assertStringContainsString('PIN-AKTIF', $report);
            $this->assertStringNotContainsString('PIN-LUAR', $report);
            $this->assertStringNotContainsString('REKAP-123', $report);
            $this->assertStringNotContainsString('catatan-khusus-uji', $report);
            $this->assertStringNotContainsString('akad-uji.docx', $report);
        }
    }

    public function test_loan_officer_cannot_access_export(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'juru_bayar', 'must_change_password' => false]));
        $this->get('/admin/pinjaman')->assertOk()->assertDontSee('Ekspor');
        $this->get(route('admin.export.pinjaman'))->assertForbidden();
    }

    private function admin(): User
    {
        $user = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $this->actingAs($user);

        return $user;
    }

    private function member(string $nip, array $attributes = []): Anggota
    {
        return Anggota::factory()->create($attributes + [
            'user_id' => User::factory()->create(['nip' => $nip, 'must_change_password' => false])->id,
        ]);
    }

    private function exportRows(string $type, array $query = [], bool $checkStyles = false): array
    {
        $response = $this->get(route('admin.export.'.$type, $query))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'admin-xlsx-');
        file_put_contents($path, $response->streamedContent());
        $reader = new Reader;
        $rows = [];
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                }
            }
            if ($checkStyles) {
                $zip = new ZipArchive;
                $this->assertTrue($zip->open($path));
                $this->assertStringContainsString('<b/>', $zip->getFromName('xl/styles.xml'));
                $this->assertMatchesRegularExpression('/<col\b[^>]+width="(1[4-9]|[2-9][0-9])(?:\.\d+)?"/', $zip->getFromName('xl/worksheets/sheet1.xml'));
                $zip->close();
            }
        } finally {
            $reader->close();
            unlink($path);
        }

        return $rows;
    }

    private function importShu(string $nip, int $year, int $total): void
    {
        $values = [$nip, $year, 100000, 250000, 12345, 50000, 678, 10000, 500, 2000, 100, 1000, 50, 150, $total];
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, ShuCsvImporter::HEADERS, ',', '"', '');
        fputcsv($stream, $values, ',', '"', '');
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        Livewire::test(ImportShuAnggota::class)
            ->set('data.csv', UploadedFile::fake()->createWithContent('input-shu.csv', $csv))
            ->call('preview')
            ->assertHasNoErrors()
            ->call('confirmImport');
    }
}
