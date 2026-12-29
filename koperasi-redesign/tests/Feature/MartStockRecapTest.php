<?php

namespace Tests\Feature;

use App\Filament\Pages\MonitoringMart;
use App\Filament\Resources\Produks\Pages\ListProduks;
use App\Filament\Support\MartStockRecap;
use App\Models\Anggota;
use App\Models\Kategori;
use App\Models\Produk;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class MartStockRecapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_stock_boundaries_are_consistent_with_the_model(): void
    {
        config(['toko.low_stock_threshold' => 4]);
        $category = $this->category();
        $negative = $this->product($category, 'Stok negatif', -1);
        $out = $this->product($category, 'Stok nol', 0);
        $one = $this->product($category, 'Stok satu', 1);
        $low = $this->product($category, 'Stok ambang', 4);
        $available = $this->product($category, 'Stok tersedia', 5);

        $this->assertSame([$negative->id, $out->id], Produk::outOfStock()->orderBy('id')->pluck('id')->all());
        $this->assertSame([$one->id, $low->id], Produk::lowStock()->orderBy('id')->pluck('id')->all());
        $this->assertSame([$available->id], Produk::availableStock()->pluck('id')->all());
        $this->assertSame(['Habis', 'Menipis', 'Tersedia'], [$negative->stockStatus(), $low->stockStatus(), $available->stockStatus()]);
    }

    public function test_recap_defaults_to_active_products_and_applies_tabs_and_filters(): void
    {
        $this->signIn();
        $category = $this->category();
        $other = $this->category('Lainnya');
        $out = $this->product($category, 'Kopi habis', 0);
        $low = $this->product($category, 'Kopi menipis', 5);
        $available = $this->product($category, 'Susu tersedia', 6);
        $otherLow = $this->product($other, 'Kopi kategori lain', 3);
        $inactive = $this->product($category, 'Kopi nonaktif', 0, false);

        $this->assertSame('1', MonitoringMart::getNavigationBadge());
        $recap = Livewire::test(MartStockRecap::class)
            ->assertSet('stockTab', 'restock')
            ->assertSet('includeInactive', false)
            ->assertCanSeeTableRecords([$out, $low, $otherLow])
            ->assertCanNotSeeTableRecords([$available, $inactive])
            ->assertSee('25,0%')
            ->assertTableActionVisible('editStock', $out);
        $this->assertSame(25, $recap->instance()->getTableRecordsPerPage());

        $recap->call('selectStockTab', 'out')->assertCanSeeTableRecords([$out])
            ->assertCanNotSeeTableRecords([$low, $otherLow])
            ->call('selectStockTab', 'low')->assertCanSeeTableRecords([$low, $otherLow])
            ->assertCanNotSeeTableRecords([$out])
            ->call('selectStockTab', 'available')->assertCanSeeTableRecords([$available])
            ->assertCanNotSeeTableRecords([$out])
            ->call('selectStockTab', 'restock')
            ->filterTable('kategori_id', $category->id)
            ->searchTable('Kopi')->assertCanSeeTableRecords([$out, $low])
            ->assertCanNotSeeTableRecords([$available, $otherLow, $inactive])
            ->assertSee('0,0%')
            ->set('includeInactive', true)->assertCanSeeTableRecords([$inactive]);

        Livewire::test(ListProduks::class)->assertTableColumnStateSet('stok', 5, $low);
    }

    public function test_default_order_prioritizes_empty_stock_and_completed_sales(): void
    {
        $this->signIn();
        $category = $this->category();
        $out = $this->product($category, 'Kopi', 0);
        $bestOut = $this->product($category, 'Teh', 0);
        $low = $this->product($category, 'Susu', 2);
        $member = Anggota::factory()->create();

        foreach ([[$out, 2, 'selesai'], [$out, 30, 'batal'], [$bestOut, 5, 'selesai'], [$low, 10, 'selesai']] as $index => [$product, $qty, $status]) {
            $order = $member->pesanans()->create(['kode' => 'REKAP-'.$index, 'status' => $status, 'total' => $qty * $product->harga, 'tanggal' => now()]);
            $order->items()->create(['produk_id' => $product->id, 'nama' => $product->nama, 'harga' => $product->harga, 'qty' => $qty, 'subtotal' => $qty * $product->harga]);
        }

        Livewire::test(MartStockRecap::class)
            ->assertCanSeeTableRecords([$bestOut, $out, $low], inOrder: true)
            ->assertTableColumnStateSet('units_sold', 5, $bestOut)
            ->assertTableColumnStateSet('units_sold', 2, $out)
            ->sortTable('units_sold', 'desc')
            ->assertCanSeeTableRecords([$low, $bestOut, $out], inOrder: true);
    }

    public function test_empty_scope_and_access_are_handled(): void
    {
        $this->signIn();
        $this->assertNull(MonitoringMart::getNavigationBadge());
        $this->get(MonitoringMart::getUrl())->assertOk()->assertSee('Rekapitulasi barang habis');
        $recap = Livewire::test(MartStockRecap::class)
            ->assertSee('Semua barang tersedia.')
            ->assertSee('Tidak ada barang yang perlu restok.');
        $this->assertNull($recap->viewData('summary')['percent']);
        $this->assertSame(0, $recap->viewData('summary')['total']);

        $this->product($this->category(), 'Produk habis', 0);
        $this->signIn('admin');
        $this->assertNull(MonitoringMart::getNavigationBadge());
        $this->get(MonitoringMart::getUrl())->assertOk()->assertDontSee('Rekapitulasi barang habis');
        Livewire::test(MartStockRecap::class)->assertForbidden();
    }

    public function test_csv_and_print_use_the_filtered_rows_and_show_report_metadata(): void
    {
        $this->signIn();
        config(['filament.admin_timezone' => 'Asia/Jakarta']);
        $this->travelTo(Carbon::parse('2026-12-27 10:12:30', 'Asia/Jakarta'));
        $category = $this->category('Bahan pokok');
        $this->product($category, 'Kopi tersedia', 6);
        $this->product($category, 'Kopi “Spesial”', 0);
        $this->product($category, 'Teh habis', 0);

        $csv = "\xEF\xBB\xBF".implode("\n", [
            '"Dibuat pada","2026-12-27 10:12:30 +07:00"',
            '"Ambang stok hampir habis",5',
            '"Nama produk",Kategori,Harga,"Stok tersedia",Terjual,Status,"Saran beli"',
            '"Kopi “Spesial”","Bahan pokok",9000,0,0,Habis,10',
            '',
        ]);

        Livewire::test(MartStockRecap::class)
            ->call('selectStockTab', 'out')->searchTable('Kopi')->filterTable('kategori_id', $category->id)
            ->call('exportCsv')->assertFileDownloaded('rekap-barang-habis-2026-12-27.csv', $csv, 'text/csv; charset=UTF-8')
            ->call('printReport')->assertDispatched('mart-stock-print')
            ->assertSee('27 Desember 2026, 10:12:30')->assertSee('Petugas Rekap')
            ->assertSeeHtml('<th scope="col">Saran beli</th>')
            ->assertSeeHtml('<td>Kopi “Spesial”</td>')
            ->assertDontSeeHtml('<td>Kopi tersedia</td>')
            ->assertDontSeeHtml('<td>Teh habis</td>')
            ->assertDontSeeHtml('<th scope="col">Gambar</th>');

        $availableCsv = "\xEF\xBB\xBF".implode("\n", [
            '"Dibuat pada","2026-12-27 10:12:30 +07:00"',
            '"Ambang stok hampir habis",5',
            '"Nama produk",Kategori,Harga,"Stok tersedia",Terjual,Status',
            '"Kopi tersedia","Bahan pokok",9000,6,0,Tersedia',
            '',
        ]);

        Livewire::test(MartStockRecap::class)
            ->call('selectStockTab', 'available')
            ->call('exportCsv')->assertFileDownloaded('rekap-barang-habis-2026-12-27.csv', $availableCsv)
            ->call('printReport')->assertDontSeeHtml('<th scope="col">Saran beli</th>');
    }

    private function signIn(string $role = 'admin_market'): User
    {
        $user = User::factory()->create(['role' => $role, 'name' => 'Petugas Rekap', 'must_change_password' => false]);
        $this->actingAs($user);

        return $user;
    }

    private function category(string $name = 'Minuman'): Kategori
    {
        return Kategori::create(['nama' => $name, 'slug' => str($name)->slug()->toString()]);
    }

    private function product(Kategori $category, string $name, int $stock, bool $active = true): Produk
    {
        return Produk::create(['kategori_id' => $category->id, 'nama' => $name, 'stok' => $stock, 'aktif' => $active, 'harga' => 9000]);
    }
}
