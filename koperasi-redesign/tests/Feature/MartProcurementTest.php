<?php

namespace Tests\Feature;

use App\Checkout;
use App\Filament\Pages\MartProcurementOrder;
use App\Filament\Pages\MonitoringMart;
use App\Filament\Resources\Produks\Pages\ListProduks;
use App\Filament\Support\MartProcurement;
use App\Filament\Support\MartProcurementOrders;
use App\Filament\Support\MartStockRecap;
use App\Models\Anggota;
use App\Models\ItemPesananPengadaan;
use App\Models\Kategori;
use App\Models\PesananPengadaan;
use App\Models\Produk;
use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MartProcurementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private MartProcurement $procurement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
        $this->admin = User::factory()->create(['role' => 'admin_market', 'must_change_password' => false, 'name' => 'Petugas Pengadaan']);
        $this->actingAs($this->admin);
        $this->procurement = app(MartProcurement::class);
    }

    public function test_numbers_are_sequential_per_jakarta_year_and_drafts_do_not_change_stock(): void
    {
        $a = $this->product('Kopi', 0);
        $b = $this->product('Teh', 3);
        $c = $this->product('Susu', 4);
        $this->travelTo(Carbon::parse('2026-12-31 23:58', 'Asia/Jakarta'));
        $first = $this->procurement->create($this->admin, [$a->id => 10]);
        $second = $this->procurement->create($this->admin, [$b->id => 7]);
        $this->travelTo(Carbon::parse('2027-01-01 00:01', 'Asia/Jakarta'));
        $third = $this->procurement->create($this->admin, [$c->id => 6]);

        $this->assertSame(['PGD-2026-0001', 'PGD-2026-0002', 'PGD-2027-0001'], [$first->nomor, $second->nomor, $third->nomor]);
        $this->assertSame([0, 3, 4], [$a->fresh()->stok, $b->fresh()->stok, $c->fresh()->stok]);
        $this->assertSame(10, $first->items()->sole()->jumlah_dipesan);
        $this->assertNull($first->items()->sole()->jumlah_diterima);
    }

    public function test_selected_recap_products_create_a_draft_directly_and_skip_reserved_products(): void
    {
        $a = $this->product('Kopi', 0);
        $b = $this->product('Teh', 3);
        $reserved = $this->product('Kakao', 0);
        $unselected = $this->product('Susu', 2);
        $existing = $this->procurement->create($this->admin, [$reserved->id => 10]);

        $recap = Livewire::test(MartStockRecap::class)->assertSee('Sudah di '.$existing->nomor);
        $this->assertFalse($recap->instance()->getTable()->isRecordSelectable($reserved->fresh()));
        $recap->call('createProcurement', [(string) $a->id, $b->id, $reserved->id]);
        $order = PesananPengadaan::query()->latest('id')->firstOrFail();
        $url = MartProcurementOrder::getUrl(['record' => $order->id]);
        $recap->assertRedirect($url)->assertNotified(Notification::make()->success()
            ->title("Draf {$order->nomor} dibuat dari 2 produk. Stok belum berubah sampai order dirilis.")
            ->body('1 produk dilewati karena sudah ada di draf lain.'));
        $this->get($url)->assertOk()->assertSee('Kembali ke daftar perlu restok');
        $this->get('/admin/monitoring-mart/pengadaan?produk[]='.$a->id)->assertNotFound();
        Livewire::test(MartProcurementOrder::class, ['record' => $order->id])
            ->assertSet('quantities.'.$a->id, 10)->assertSet('quantities.'.$b->id, 7);
        $this->assertSame([$a->id => 10, $b->id => 7], $order->items()->orderBy('produk_id')->pluck('jumlah_dipesan', 'produk_id')->all());
        $this->assertNull($unselected->openProcurementItem);
        $this->assertSame([0, 3], [$a->fresh()->stok, $b->fresh()->stok]);
        $this->get(MonitoringMart::getUrl(['tab' => 'pengadaan']))->assertOk()->assertSee($order->nomor);
    }

    public function test_unselected_recap_creates_a_draft_from_all_filtered_pages_on_the_active_tab(): void
    {
        $ids = collect(range(1, 27))->map(fn (int $number): int => $this->product("Uji {$number}", 2)->id)->all();
        $category = Produk::findOrFail($ids[0])->kategori_id;
        $different = $this->product('Uji berbeda kategori', 2);
        $different->update(['kategori_id' => Kategori::create(['nama' => 'Makanan', 'slug' => 'makanan'])->id]);
        $this->product('Uji habis', 0);
        $this->product('Uji tersedia', 9);
        $this->product('Produk lain', 3);
        $inactive = $this->product('Uji nonaktif', 2);
        $inactive->update(['aktif' => false]);
        $this->procurement->create($this->admin, [$ids[0] => 8]);

        $recap = Livewire::test(MartStockRecap::class)->call('selectStockTab', 'low')
            ->filterTable('kategori_id', $category)->searchTable('Uji')
            ->assertSee('Buat order restok (26 produk)');
        $this->assertSame(25, $recap->instance()->getTableRecords()->count());
        $this->assertEqualsCanonicalizing(array_map('strval', array_slice($ids, 1)), $recap->instance()->selectableProcurementKeys());
        $recap->call('createProcurement', [])->assertHasNoErrors();
        $draft = PesananPengadaan::query()->latest('id')->firstOrFail();
        $recap->assertRedirect(MartProcurementOrder::getUrl(['record' => $draft->id]));
        $this->assertSame(array_fill_keys(array_slice($ids, 1), 8), $draft->items()->orderBy('produk_id')->pluck('jumlah_dipesan', 'produk_id')->all());
        $this->assertSame([2], Produk::query()->whereKey($ids)->pluck('stok')->unique()->values()->all());
    }

    public function test_replaying_creation_cannot_duplicate_a_draft_and_no_eligible_products_create_nothing(): void
    {
        $low = $this->product('Kopi menipis', 3);
        $record = $this->procurement->createFromSuggestions($this->admin, [$low->id], false);
        $this->assertNotNull($record['order']);
        $repeat = $this->procurement->createFromSuggestions($this->admin, [$low->id], false);
        $this->assertSame(['order' => null, 'count' => 0, 'skipped' => 1], $repeat);
        Livewire::test(MartStockRecap::class)->assertSee('Buat order restok (0 produk)')
            ->call('createProcurement', [])->assertNotified('Tidak ada produk yang bisa ditambahkan.');
        $this->assertDatabaseCount('pesanan_pengadaan', 1);
        $this->assertDatabaseCount('item_pesanan_pengadaan', 1);
        $this->assertSame(3, $low->fresh()->stok);
    }

    public function test_row_action_creates_or_appends_to_the_latest_draft_owned_by_the_current_admin(): void
    {
        $first = $this->product('Kopi', 3);
        $recap = Livewire::test(MartStockRecap::class)->callTableAction('addToProcurement', $first)->assertHasNoErrors();
        $older = PesananPengadaan::query()->sole();
        $recap->assertNotified("Kopi ditambahkan ke {$older->nomor}.");
        $latestProduct = $this->product('Teh', 0);
        $latest = $this->procurement->create($this->admin, [$latestProduct->id => 10]);
        $otherAdmin = User::factory()->create(['role' => 'admin_market']);
        $theirProduct = $this->product('Susu', 0);
        $theirs = $this->procurement->create($otherAdmin, [$theirProduct->id => 10]);

        $next = $this->product('Kakao', 4);
        Livewire::test(MartStockRecap::class)->callTableAction('addToProcurement', $next)
            ->assertNotified("Kakao ditambahkan ke {$latest->nomor}.");
        $this->assertSame([$latestProduct->id => 10, $next->id => 6], $latest->items()->orderBy('produk_id')->pluck('jumlah_dipesan', 'produk_id')->all());
        $this->assertSame(1, $older->items()->count());
        $this->assertSame(1, $theirs->items()->count());
        $repeat = $this->procurement->addSuggestedProduct($otherAdmin, $next->id, false);
        $this->assertFalse($repeat['added']);
        $this->assertSame($latest->id, $repeat['order']->id);
        $this->assertSame(4, $next->fresh()->stok);
        $this->assertDatabaseCount('pesanan_pengadaan', 3);
    }

    public function test_draft_can_change_quantities_add_remove_products_and_block_overlapping_drafts(): void
    {
        $a = $this->product('Kopi', 0);
        $b = $this->product('Teh', 3);
        $c = $this->product('Susu', 0);
        $d = $this->product('Biskuit', 4);
        $order = $this->procurement->create($this->admin, [$a->id => 10, $b->id => 7]);
        $this->invalid(fn () => $this->procurement->create($this->admin, [$a->id => 1]), 'order', "Kopi sudah di {$order->nomor}. Pilih produk lain.");
        $other = $this->procurement->create($this->admin, [$c->id => 10]);
        $this->invalid(fn () => $this->procurement->update($this->admin, $other->id, [$a->id => 2]), 'order', "Kopi sudah di {$order->nomor}. Pilih produk lain.");

        $page = Livewire::test(MartProcurementOrder::class, ['record' => $order->id])
            ->set('productSearch', 'Susu')->assertSee('Produk yang bisa ditambahkan tidak ditemukan.')
            ->set('productSearch', 'Biskuit')->assertSee('Biskuit')
            ->call('addProduct', $d->id)->assertSet('quantities.'.$d->id, 6)
            ->call('removeProduct', $a->id)->set('quantities.'.$b->id, 9)
            ->call('saveDraft')->assertHasNoErrors();
        $page->assertRedirect(MartProcurementOrder::getUrl(['record' => $order->id]));
        $this->assertSame([$b->id => 9, $d->id => 6], $order->items()->orderBy('produk_id')->pluck('jumlah_dipesan', 'produk_id')->all());
        $this->procurement->create($this->admin, [$a->id => 3]);
        $this->assertSame(0, $a->fresh()->stok);
        $this->assertSame(3, $b->fresh()->stok);
        $this->assertSame(4, $d->fresh()->stok);
    }

    public function test_release_adds_actual_quantities_to_the_latest_stock_after_checkout(): void
    {
        $a = $this->product('Kopi', 3);
        $b = $this->product('Teh', 0);
        $order = $this->procurement->create($this->admin, [$a->id => 7, $b->id => 10]);
        $items = $order->items()->get()->keyBy('produk_id');
        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['role' => 'anggota', 'must_change_password' => false])->id]);

        $this->actingAs($member->user)->get(route('products.show', ['product' => $a->id]))
            ->assertOk()->assertViewHas('product', fn (array $product): bool => $product['stock'] === 3);
        app(Checkout::class)->place($member, [['id' => $a->id, 'qty' => 2]], null);

        $this->actingAs($this->admin);
        Livewire::test(MartProcurementOrder::class, ['record' => $order->id])
            ->call('openRelease')->assertDispatched('open-modal', id: 'procurement-release')
            ->assertSet('received.'.$items[$a->id]->id, 7)
            ->set('received.'.$items[$a->id]->id, 6)
            ->set('received.'.$items[$b->id]->id, 0)
            ->call('releaseOrder')->assertHasNoErrors();

        $this->assertSame(7, $a->fresh()->stok);
        $this->assertSame(0, $b->fresh()->stok);
        $this->assertSame(PesananPengadaan::RELEASED, $order->fresh()->status);
        $this->assertSame($this->admin->id, $order->fresh()->dirilis_oleh);
        $this->assertNotNull($order->fresh()->dirilis_pada);
        $this->assertSame([7, 6, 1, 7], array_values($items[$a->id]->fresh()->only('jumlah_dipesan', 'jumlah_diterima', 'stok_sebelum', 'stok_sesudah')));
        $this->assertSame([10, 0, 0, 0], array_values($items[$b->id]->fresh()->only('jumlah_dipesan', 'jumlah_diterima', 'stok_sebelum', 'stok_sesudah')));
        Livewire::test(ListProduks::class)->assertTableColumnStateSet('stok', 7, $a);
        $this->actingAs($member->user)->get(route('products.show', ['product' => $a->id]))
            ->assertOk()->assertViewHas('product', fn (array $product): bool => $product['stock'] === 7);
    }

    public function test_release_requires_saved_items_and_at_least_one_positive_integer_quantity(): void
    {
        $product = $this->product('Kopi', 0);
        $order = $this->procurement->create($this->admin, [$product->id => 10]);
        $id = $order->items()->sole()->id;
        foreach ([-1, '1.5', ''] as $invalid) {
            $this->invalid(fn () => $this->procurement->release($this->admin, $order->id, [$id => $invalid]), 'received.'.$id, 'Isi jumlah dengan angka bulat, minimal 0.');
        }
        $this->invalid(fn () => $this->procurement->update($this->admin, $order->id, [$product->id => 0]), 'quantities.'.$product->id, 'Isi jumlah dengan angka bulat, minimal 1.');
        $this->invalid(fn () => $this->procurement->release($this->admin, $order->id, [$id => 0]), 'order', 'Minimal satu produk harus diterima.');
        $this->invalid(fn () => $this->procurement->release($this->admin, $order->id, [$id => 1], [$id => 99]), 'order', 'Isi order sudah berubah. Buka kembali konfirmasi rilis.');
        $this->procurement->update($this->admin, $order->id, []);
        $this->invalid(fn () => $this->procurement->release($this->admin, $order->id, []), 'order', 'Tambahkan minimal satu produk sebelum merilis order.');
        $this->assertSame(0, $product->fresh()->stok);
    }

    public function test_processed_orders_reject_every_mutation_and_cancel_does_not_change_stock(): void
    {
        $a = $this->product('Kopi', 0);
        $b = $this->product('Teh', 3);
        $released = $this->procurement->create($this->admin, [$a->id => 10]);
        $cancelled = $this->procurement->create($this->admin, [$b->id => 7]);
        $id = $released->items()->sole()->id;
        $this->procurement->release($this->admin, $released->id, [$id => 2]);
        Livewire::test(MartProcurementOrder::class, ['record' => $cancelled->id])
            ->call('cancelOrder')->assertHasNoErrors();

        foreach ([$released->id, $cancelled->id] as $orderId) {
            $this->invalid(fn () => $this->procurement->release($this->admin, $orderId, [$id => 10]), 'order', MartProcurement::PROCESSED);
            $this->invalid(fn () => $this->procurement->cancel($this->admin, $orderId), 'order', MartProcurement::PROCESSED);
            $this->invalid(fn () => $this->procurement->update($this->admin, $orderId, []), 'order', MartProcurement::PROCESSED);
        }
        $this->assertSame([2, 3], [$a->fresh()->stok, $b->fresh()->stok]);
        $this->assertSame(PesananPengadaan::CANCELLED, $cancelled->fresh()->status);
        $this->assertNotNull($cancelled->fresh()->dibatalkan_pada);
        $this->assertNull($cancelled->items()->sole()->jumlah_diterima);
        Livewire::test(MartProcurementOrders::class)
            ->assertCanSeeTableRecords([$cancelled, $released], inOrder: true)
            ->filterTable('status', PesananPengadaan::RELEASED)->searchTable($released->nomor)
            ->assertCanSeeTableRecords([$released])->assertCanNotSeeTableRecords([$cancelled]);
    }

    public function test_release_rolls_back_every_stock_update_if_a_later_item_cannot_be_saved(): void
    {
        $a = $this->product('Kopi', 0);
        $b = $this->product('Teh', 3);
        $order = $this->procurement->create($this->admin, [$a->id => 10, $b->id => 7]);
        $items = $order->items()->get()->keyBy('produk_id');
        Event::listen('eloquent.updating: '.ItemPesananPengadaan::class, fn (ItemPesananPengadaan $item): bool => $item->produk_id !== $b->id);

        try {
            $this->procurement->release($this->admin, $order->id, [$items[$a->id]->id => 9, $items[$b->id]->id => 6]);
            $this->fail('Penyimpanan item kedua semestinya gagal.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Order restok gagal disimpan.', $exception->getMessage());
        }

        $this->assertSame([0, 3], [$a->fresh()->stok, $b->fresh()->stok]);
        $this->assertSame(PesananPengadaan::DRAFT, $order->fresh()->status);
        $this->assertSame([null, null], $order->items()->pluck('jumlah_diterima')->all());
    }

    public function test_non_store_admin_cannot_open_or_modify_procurement(): void
    {
        $product = $this->product('Kopi', 0);
        $order = $this->procurement->create($this->admin, [$product->id => 10]);
        $other = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $this->actingAs($other)->get(MartProcurementOrder::getUrl(['record' => $order->id]))->assertForbidden();
        Livewire::test(MartProcurementOrders::class)->assertForbidden();
        Livewire::test(MartStockRecap::class)->assertForbidden();

        try {
            $this->procurement->release($other, $order->id, [$order->items()->sole()->id => 10]);
            $this->fail('Admin umum semestinya ditolak.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame(0, $product->fresh()->stok);
    }

    private function product(string $name, int $stock): Produk
    {
        $category = Kategori::query()->firstOrCreate(['slug' => 'minuman'], ['nama' => 'Minuman']);

        return Produk::create(['kategori_id' => $category->id, 'nama' => $name, 'stok' => $stock, 'aktif' => true, 'harga' => 9000]);
    }

    private function invalid(Closure $action, string $key, string $message): void
    {
        try {
            $action();
            $this->fail('Operasi semestinya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertSame($message, $exception->errors()[$key][0] ?? null);
        }
    }
}
