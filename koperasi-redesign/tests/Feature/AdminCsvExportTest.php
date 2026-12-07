<?php

namespace Tests\Feature;

use App\Filament\Resources\Anggotas\Pages\ListAnggotas;
use App\Filament\Resources\Pesanans\Pages\ListPesanans;
use App\Filament\Resources\ShuPeriodes\Pages\ListShuPeriodes;
use App\Filament\Resources\SimpananTransaksis\Pages\ListSimpananTransaksis;
use App\Http\Controllers\AdminCsvExportController;
use App\Models\Anggota;
use App\Models\Pesanan;
use App\Models\ShuAnggota;
use App\Models\ShuPeriode;
use App\Models\SimpananTransaksi;
use App\Models\User;
use App\ShuCsvImporter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdminCsvExportTest extends TestCase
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

    public function test_exports_are_admin_only_and_download_with_utf8_bom_and_date_in_filename(): void
    {
        $routes = [
            'admin.export.anggota' => 'anggota-'.now()->format('Y-m-d').'.csv',
            'admin.export.simpanan' => 'transaksi-simpanan-'.now()->format('Y-m-d').'.csv',
            'admin.export.shu' => 'shu-per-anggota-'.now()->format('Y-m-d').'.csv',
            'admin.export.pesanan' => 'pesanan-'.now()->format('Y-m-d').'.csv',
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
            $this->get(route($route))->assertDownload($filename);
        }
    }

    public function test_member_export_contains_general_data_but_no_password_or_session_fields(): void
    {
        $this->admin();
        $member = $this->member('EXPORT-001', ['nama' => 'Anggota Uji Ekspor', 'nomor_anggota' => 'DEMO-100001']);
        $csv = $this->csvContent('members');

        $this->assertSame(
            ['nip', 'nama', 'nomor_anggota', 'pangkat_golongan', 'jabatan', 'tanggal_masuk', 'tanggal_keluar', 'status'],
            $this->parseCsv($csv)[0],
        );
        $this->assertStringContainsString('EXPORT-001', $csv);
        $this->assertStringContainsString($member->nama, $csv);
        $this->assertStringNotContainsString('password', strtolower($csv));
        $this->assertStringNotContainsString('remember_token', strtolower($csv));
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

        $csv = $this->csvContent('savings', [
            'tahun' => 2025,
            'jenis' => 'wajib',
            'anggota_id' => $member->id,
        ]);
        $rows = $this->parseCsv($csv);
        $this->assertSame(['nip', 'nama', 'jenis', 'tipe', 'jumlah', 'tanggal', 'keterangan'], $rows[0]);
        $this->assertCount(3, $rows);
        $this->assertSame('EXPORT-SIMP-1', $rows[1][0]);
        $this->assertSame('setor', $rows[1][3]);
        $this->assertSame('koreksi', $rows[2][3]);
        $this->assertStringNotContainsString('Anggota lain', $csv);
        $this->assertStringNotContainsString('Tahun lain', $csv);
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

        $csv = $this->csvContent('shu', ['shu_tahun' => 2037, 'shu_anggota' => $member->id]);
        $rows = $this->parseCsv($csv);
        $this->assertSame(ShuCsvImporter::HEADERS, $rows[0]);
        $this->assertCount(2, $rows);
        $this->assertSame('EXPORT-SHU-1', $rows[1][0]);
        $this->assertSame('2037', $rows[1][1]);
        $this->assertSame('13833', $rows[1][14]);
        $this->assertSame("\xEF\xBB\xBF", substr($csv, 0, 3));

        Livewire::test(\App\Filament\Resources\ShuPeriodes\Pages\ImportShuAnggota::class)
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

        $rows = $this->parseCsv($this->csvContent('orders'));
        $this->assertSame(['nomor', 'anggota', 'tanggal', 'item', 'status'], $rows[0]);
        $this->assertSame(['ORD-EXPORT-1', $member->nama, '2025-03-04 10:30:00', 'Barang Fiktif x 2', 'baru'], $rows[1]);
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

    private function csvContent(string $type, array $query = []): string
    {
        $request = Request::create('/admin/export/'.$type.'.csv', 'GET', $query);
        $controller = app(AdminCsvExportController::class);
        $response = match ($type) {
            'members' => $controller->members($request),
            'savings' => $controller->savings($request),
            'shu' => $controller->shu($request),
            'orders' => $controller->orders($request),
        };
        ob_start();
        $response->getCallback()();
        $content = ob_get_clean();

        return $content;
    }

    private function parseCsv(string $content): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, substr($content, 3));
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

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

        Livewire::test(\App\Filament\Resources\ShuPeriodes\Pages\ImportShuAnggota::class)
            ->set('data.csv', UploadedFile::fake()->createWithContent('input-shu.csv', $csv))
            ->call('preview')
            ->assertHasNoErrors()
            ->call('confirmImport');
    }
}
