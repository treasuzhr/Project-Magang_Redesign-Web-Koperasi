<?php

namespace Tests\Feature;

use App\AdminCatalog;
use App\AdminLoans;
use App\AdminOrders;
use App\Filament\Resources\Kategoris\KategoriResource;
use App\Filament\Resources\Kategoris\Pages\CreateKategori;
use App\Filament\Resources\Kategoris\Pages\EditKategori;
use App\Filament\Resources\Kategoris\Pages\ListKategoris;
use App\Filament\Resources\Produks\Pages\CreateProduk;
use App\Filament\Resources\Produks\Pages\EditProduk;
use App\Filament\Resources\Produks\Pages\ListProduks;
use App\Filament\Resources\Produks\ProdukResource;
use App\Models\Anggota;
use App\Models\Kategori;
use App\Models\PinjamanJenis;
use App\Models\Produk;
use App\Models\User;
use App\ProductCsvImporter;
use App\PublicImageUrl;
use Database\Seeders\BundledProductPhotoSeeder;
use Database\Seeders\CooperativeDemoSeeder;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminCatalogTest extends TestCase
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
        $this->actingAs(User::factory()->create(['role' => 'admin_market', 'must_change_password' => false]));
    }

    private function category(): Kategori
    {
        return app(AdminCatalog::class)->saveCategory(['nama' => 'Kategori Fiktif']);
    }

    private function csv(string $content): array
    {
        $file = UploadedFile::fake()->createWithContent('produk.csv', $content);

        return app(ProductCsvImporter::class)->import($file->getRealPath());
    }

    private function input(Kategori $category, string $name = 'Produk Fiktif'): array
    {
        return ['nama' => $name, 'kategori_id' => $category->id, 'harga' => 1000, 'aktif' => true];
    }

    public function test_create_edit_and_confirm_delete_an_unordered_product(): void
    {
        Storage::fake('public');
        $this->admin();
        $category = $this->category();
        Livewire::test(CreateProduk::class)->fillForm($this->input($category) + ['foto' => UploadedFile::fake()->image('produk.jpg')])->call('create')->assertHasNoFormErrors();
        $product = Produk::where('nama', 'Produk Fiktif')->firstOrFail();
        Storage::disk('public')->assertExists($product->foto);
        $this->assertMatchesRegularExpression('#^produk/[0-9a-f-]+\.jpg$#', $product->foto);
        $oldPhoto = $product->foto;
        $edit = Livewire::test(EditProduk::class, ['record' => (string) $product->id])
            ->assertActionExists('backToProducts', fn (Action $action): bool => $action->getUrl() === ProdukResource::getUrl('index'))
            ->fillForm(['harga' => 0, 'aktif' => false])
            ->set('data.foto', [])
            ->set('data.foto', UploadedFile::fake()->image('pengganti.webp'));
        $edit->call('save')->assertHasNoFormErrors();
        $product = $product->fresh();
        $this->assertNotSame($oldPhoto, $product->foto);
        Storage::disk('public')->assertMissing($oldPhoto);
        Storage::disk('public')->assertExists($product->foto);
        $this->assertSame(0, $product->fresh()->harga);
        $this->assertFalse($product->fresh()->aktif);
        $this->assertTrue(ProdukResource::canDelete($product));
        $this->assertFalse(ProdukResource::canDeleteAny());
        $replacementPhoto = $product->foto;
        $table = Livewire::test(ListProduks::class)->set('activeTab', 'nonaktif')
            ->assertTableActionVisible('delete', $product)
            ->mountTableAction('delete', $product)
            ->assertActionMounted(TestAction::make('delete')->table($product))
            ->assertMountedActionModalSee('Produk ini akan dihapus dari katalog.');
        $this->assertModelExists($product);

        $table->call('callMountedAction')->assertHasNoTableActionErrors();
        $this->assertModelMissing($product);
        Storage::disk('public')->assertMissing($replacementPhoto);
    }

    public function test_edit_stock_replaces_current_quantity_only_when_filled(): void
    {
        $this->admin();
        $product = Produk::create($this->input($this->category()) + ['stok' => 2]);
        Livewire::test(EditProduk::class, ['record' => $product->id])
            ->assertSee('Atur stok menjadi')->assertSee('Stok sekarang: 2')
            ->assertSee('Angka ini menggantikan stok sekarang. Untuk barang yang datang, pakai order restok.')
            ->assertSet('data.stok', null)
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(2, $product->fresh()->stok);

        Livewire::test(EditProduk::class, ['record' => $product->id])->fillForm(['stok' => 1])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(1, $product->fresh()->stok);
    }

    public function test_ordered_product_cannot_be_deleted_and_its_order_items_keep_the_product_link(): void
    {
        $this->admin();
        $product = Produk::create($this->input($this->category()));
        $member = Anggota::factory()->create();
        $order = $member->pesanans()->create(['kode' => 'ORD-PRODUK-UJI', 'status' => 'batal', 'total' => 1000, 'tanggal' => now()]);
        $item = $order->items()->create(['produk_id' => $product->id, 'nama' => $product->nama, 'harga' => 1000, 'qty' => 1, 'subtotal' => 1000]);
        $before = $item->fresh()->getAttributes();

        Livewire::test(ListProduks::class)->assertTableActionHidden('delete', $product)
            ->assertSee('Terjual 0')
            ->mountTableAction('delete', $product)
            ->assertActionNotMounted(TestAction::make('delete')->table($product));
        Livewire::test(EditProduk::class, ['record' => (string) $product->id])
            ->assertSee('Pernah dipesan. Nonaktifkan produk lewat kolom Aktif.');

        $this->assertFalse(ProdukResource::canDelete($product));
        $this->assertFalse(app(AdminCatalog::class)->deleteProduct($product));
        $this->assertModelExists($product);
        $this->assertSame($before, $item->fresh()->getAttributes());
    }

    public function test_product_sales_count_only_completed_order_items(): void
    {
        $this->admin();
        $category = $this->category();
        $product = Produk::create($this->input($category, 'Produk penjualan'));
        $otherProduct = Produk::create($this->input($category, 'Produk lainnya'));
        $member = Anggota::factory()->create();

        foreach ([['selesai', 3, 1200], ['selesai', 2, 1700], ['baru', 10, 500], ['diproses', 10, 500], ['siap', 10, 500], ['batal', 10, 500]] as $index => [$status, $quantity, $price]) {
            $order = $member->pesanans()->create([
                'kode' => 'ORD-PENJUALAN-'.$index, 'status' => $status, 'total' => $quantity * $price + 1000, 'tanggal' => now(),
            ]);
            $order->items()->create([
                'produk_id' => $product->id, 'nama' => $product->nama, 'harga' => $price,
                'qty' => $quantity, 'subtotal' => $quantity * $price,
            ]);
            $order->items()->create([
                'produk_id' => $otherProduct->id, 'nama' => $otherProduct->nama, 'harga' => 1000,
                'qty' => 1, 'subtotal' => 1000,
            ]);
        }

        Livewire::test(ListProduks::class)->searchTable('Produk penjualan')
            ->assertSee('Terjual 5')->assertDontSee('Terjual 5 unit');
        Livewire::test(EditProduk::class, ['record' => (string) $product->id])
            ->assertSee('Jumlah terjual')->assertDontSee('Omzet')
            ->set('data.aktif', false)->assertSchemaComponentStateSet('units_sold', '5', 'form');
    }

    public function test_product_list_shows_ascending_sort_and_first_click_reverses_it(): void
    {
        $this->admin();
        $category = $this->category();
        $last = Produk::create($this->input($category, 'Z Produk Uji'));
        $first = Produk::create($this->input($category, 'A Produk Uji'));

        $list = Livewire::test(ListProduks::class)
            ->assertSet('activeTab', 'aktif')
            ->assertCanSeeTableRecords([$first, $last], inOrder: true)
            ->assertSeeHtml('aria-sort="ascending"');
        $this->assertSame(['semua', 'aktif', 'nonaktif'], array_keys($list->instance()->getCachedTabs()));

        $list->call('sortTable', 'nama')
            ->assertCanSeeTableRecords([$last, $first], inOrder: true)
            ->assertSeeHtml('aria-sort="descending"');
    }

    public function test_product_form_groups_details_and_photo_status_in_sections(): void
    {
        $this->admin();

        Livewire::test(CreateProduk::class)
            ->assertSee('Informasi produk')
            ->assertSee('Foto dan status')
            ->assertSee('Pilih foto produk')
            ->assertSee('Pilih foto')
            ->assertSee('JPG, PNG, atau WebP. Maksimal 2 MB.')
            ->assertSeeHtml("panelAspectRatio: '1:1'")
            ->assertSeeHtml("imagePreviewHeight: '200'")
            ->assertSeeHtml('produk-image-layout')
            ->assertSeeHtml('produk-info-card')
            ->assertSeeHtml('produk-photo-card')
            ->assertSee('Produk nonaktif tidak tampil di toko.')
            ->assertSee('Jelaskan produk secara singkat: bahan, ukuran, atau keterangan lain.');
    }

    public function test_negative_fractional_and_nonnumeric_prices_are_rejected(): void
    {
        $this->admin();
        $category = $this->category();
        foreach ([-1, '1.5', 'bukan angka'] as $price) {
            Livewire::test(CreateProduk::class)->fillForm(array_replace($this->input($category), ['harga' => $price]))->call('create')->assertHasFormErrors(['harga']);
        }
        $this->assertSame(0, Produk::count());
    }

    public function test_photo_rejects_nonimages_and_files_over_two_megabytes(): void
    {
        Storage::fake('public');
        $this->admin();
        $category = $this->category();
        $oversize = UploadedFile::fake()->image('besar.jpg');
        file_put_contents($oversize->getRealPath(), str_repeat(' ', 2049 * 1024), FILE_APPEND);
        foreach ([
            UploadedFile::fake()->create('dokumen.pdf', 20, 'application/pdf'),
            UploadedFile::fake()->createWithContent('gambar.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            $oversize,
        ] as $photo) {
            Livewire::test(CreateProduk::class)->fillForm($this->input($category) + ['foto' => $photo])->call('create')->assertHasFormErrors(['foto']);
        }
        $this->assertSame(0, Produk::count());
    }

    public function test_category_images_are_uploaded_with_random_names_and_cleaned_up(): void
    {
        Storage::fake('public');
        $this->admin();
        $create = Livewire::test(CreateKategori::class);
        $create->assertSee('Pilih gambar')
            ->assertSee('JPG, PNG, atau WebP. Maksimal 2 MB.')
            ->assertSeeHtml("panelLayout: 'integrated'")
            ->assertSeeHtml("imagePreviewHeight: '160'")
            ->assertSeeHtml("uploadingMessage: 'Gambar sedang diunggah...'")
            ->assertSeeHtml('kategori-image-upload')
            ->assertSeeHtml('aria-label="Pilih gambar baru"')
            ->assertSeeHtml('kategori-image-live-status')
            ->assertSeeHtml('FilePond:processfileprogress')
            ->assertSeeHtml('fi-sc-flex')
            ->assertSeeHtml('id="form.foto"')
            ->assertSeeHtml('wire:target="create,data.foto"')
            ->fillForm(['nama' => 'Kategori Bergambar', 'foto' => UploadedFile::fake()->image('kategori.jpg')])
            ->call('create')->assertHasNoFormErrors()->assertRedirect(KategoriResource::getUrl('index'));
        $category = Kategori::where('slug', 'kategori-bergambar')->firstOrFail();
        Storage::disk('public')->assertExists($category->foto);
        $this->assertMatchesRegularExpression('#^kategori/[0-9a-f-]+\.jpg$#', $category->foto);

        $oldPhoto = $category->foto;
        $edit = Livewire::test(EditKategori::class, ['record' => (string) $category->id]);
        $edit->assertActionExists('backToCategories', fn (Action $action): bool => $action->getUrl() === KategoriResource::getUrl('index'))
            ->assertActionDoesNotExist('delete')
            ->assertSeeHtml('wire:target="save,data.foto"')
            ->assertSee('Ganti gambar')
            ->assertSee('Hapus gambar')
            ->assertSeeHtml("document.getElementById('form.foto')")
            ->fillForm(['nama' => 'Kategori Bergambar'])
            ->call('save')->assertHasNoFormErrors()->assertRedirect(KategoriResource::getUrl('index'));
        $this->assertSame($oldPhoto, $category->fresh()->foto);
        Storage::disk('public')->assertExists($oldPhoto);

        $cancelReplacement = Livewire::test(EditKategori::class, ['record' => (string) $category->id])
            ->set('data.foto', [])
            ->set('data.foto', UploadedFile::fake()->image('batal.png'));
        $cancelReplacement->assertSee('Pengunggahan selesai. Tekan Simpan untuk menyimpan.')
            ->callFormComponentAction('categoryImageActions', 'cancelCategoryImageChange')
            ->assertHasNoFormComponentActionErrors();
        $this->assertContains($oldPhoto, Arr::wrap($cancelReplacement->get('data.foto')));
        Storage::disk('public')->assertExists($oldPhoto);

        Livewire::test(EditKategori::class, ['record' => (string) $category->id])
            ->set('data.foto', [])
            ->set('data.foto', UploadedFile::fake()->image('gagal.png'))
            ->fillForm(['nama' => ''])
            ->call('save')->assertHasFormErrors(['nama'])->assertSet('data.nama', '');
        $this->assertSame($oldPhoto, $category->fresh()->foto);
        Storage::disk('public')->assertExists($oldPhoto);

        Livewire::test(EditKategori::class, ['record' => (string) $category->id])
            ->set('data.foto', [])
            ->set('data.foto', UploadedFile::fake()->image('baru.png'))
            ->call('save')->assertHasNoFormErrors()->assertRedirect(KategoriResource::getUrl('index'));
        $category = $category->fresh();
        $this->assertNotSame($oldPhoto, $category->foto);
        Storage::disk('public')->assertMissing($oldPhoto);

        $newPhoto = $category->foto;
        Livewire::test(EditKategori::class, ['record' => (string) $category->id])
            ->callFormComponentAction('categoryImageActions', 'deleteCategoryImage')
            ->assertHasNoFormComponentActionErrors()
            ->call('save')->assertHasNoFormErrors()->assertRedirect(KategoriResource::getUrl('index'));
        $this->assertNull($category->fresh()->foto);
        Storage::disk('public')->assertMissing($newPhoto);

        $category->delete();
        Storage::disk('public')->assertMissing($newPhoto);
    }

    public function test_uploaded_image_preview_uses_the_admin_origin_for_the_default_storage_url(): void
    {
        config(['app.url' => 'http://localhost:8000']);
        URL::useOrigin('http://127.0.0.1:8000');
        Storage::fake('public', ['url' => 'http://localhost:8000/storage']);

        $path = UploadedFile::fake()->image('kategori.jpg')->storeAs('kategori', 'kategori.jpg', 'public');
        $images = app(PublicImageUrl::class);

        $this->assertSame('http://localhost:8000/storage/kategori/kategori.jpg', $images->resolve($path));
        $this->assertSame('http://127.0.0.1:8000/storage/kategori/kategori.jpg', $images->uploadedFile($path)['url']);
    }

    public function test_bundled_catalog_photos_work_without_uploaded_files_and_prefer_local_uploads(): void
    {
        Storage::fake('public');
        $images = app(PublicImageUrl::class);
        $photos = config('bundled_images.products');

        foreach ($photos as $name => $path) {
            $product = new Produk(['nama' => $name, 'foto' => 'images/demo/product-generic.png']);
            $url = asset('assets/images/shared/'.$path);
            $this->assertSame($url, $images->resolve($product->foto));
            $this->assertSame($url, $images->resolve($path));
            $this->assertSame($url, $images->uploadedFile($path)['url']);
        }

        $path = $photos['ADEM SARI CHINGKU'];
        Storage::disk('public')->put($path, UploadedFile::fake()->image('foto.jpg')->getContent());
        $product = new Produk(['nama' => 'ADEM SARI CHINGKU', 'foto' => $path]);
        $this->assertSame(Storage::disk('public')->url($path), $images->resolve($product->foto));
        $product->foto = null;
        $this->assertSame(asset('images/demo/placeholder.png'), $images->resolve($product->foto));
    }

    public function test_product_photo_seeder_fills_empty_photos_and_preserves_uploads(): void
    {
        $this->admin();
        $category = $this->category();
        $empty = Produk::create($this->input($category, 'AGAR NUTRIJEL COKLAT') + ['foto' => null]);
        $uploaded = Produk::create(array_replace($this->input($category, 'ADEM SARI CHINGKU'), ['foto' => 'produk/unggahan-uji.jpg']));
        $unmapped = Produk::create($this->input($category, 'Produk Tanpa Aset') + ['foto' => null]);

        $this->seed(BundledProductPhotoSeeder::class);
        $this->seed(BundledProductPhotoSeeder::class);

        $path = 'assets/images/shared/'.config('bundled_images.products')['AGAR NUTRIJEL COKLAT'];
        $this->assertSame($path, $empty->fresh()->foto);
        $this->assertSame('produk/unggahan-uji.jpg', $uploaded->fresh()->foto);
        $this->assertNull($unmapped->fresh()->foto);
        $this->get('/produk')->assertOk()->assertSee(asset($path), false);
    }

    public function test_category_image_rejects_svg_and_files_over_two_megabytes(): void
    {
        Storage::fake('public');
        $this->admin();
        $oversize = UploadedFile::fake()->image('besar.jpg')->size(2049);
        foreach ([
            [
                'file' => UploadedFile::fake()->createWithContent('gambar.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
                'message' => 'Format gambar tidak didukung. Pilih JPG, PNG, atau WebP.',
            ],
            [
                'file' => $oversize,
                'message' => 'Ukuran gambar melebihi 2 MB. Pilih gambar maksimal 2 MB.',
            ],
        ] as $invalidUpload) {
            Livewire::test(CreateKategori::class)
                ->fillForm(['nama' => 'Kategori Invalid', 'foto' => $invalidUpload['file']])
                ->call('create')->assertHasFormErrors(['foto'])
                ->assertSet('data.nama', 'Kategori Invalid')->assertSee($invalidUpload['message']);
        }
        $this->assertSame(0, Kategori::count());
    }

    public function test_category_slug_crud_uniqueness_and_guard_against_deleting_used_categories(): void
    {
        $this->admin();
        Livewire::test(CreateKategori::class)->fillForm(['nama' => 'Kategori Kantor'])->call('create')->assertHasNoFormErrors();
        $category = Kategori::where('slug', 'kategori-kantor')->firstOrFail();
        Livewire::test(EditKategori::class, ['record' => (string) $category->id])->fillForm(['nama' => 'Kategori Harian'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('kategori-harian', $category->fresh()->slug);
        Livewire::test(CreateKategori::class)->fillForm(['nama' => 'Kategori Harian'])->call('create')->assertHasFormErrors(['nama']);
        Livewire::test(CreateKategori::class)->fillForm(['nama' => '!!!'])->call('create')->assertHasFormErrors(['nama']);
        try {
            app(AdminCatalog::class)->saveCategory(['nama' => 'Kategori Harian']);
            $this->fail('Slug duplikat harus ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('slug', $exception->errors());
        }
        app(AdminCatalog::class)->saveProduct($this->input($category));
        $this->assertFalse(KategoriResource::canDelete($category->fresh()));
        Livewire::test(ListKategoris::class)->assertTableActionDisabled('delete', $category);
        try {
            app(AdminCatalog::class)->deleteCategory($category);
            $this->fail('Kategori berproduk tidak boleh dihapus.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('kategoris', ['id' => $category->id]);
        }
        $empty = app(AdminCatalog::class)->saveCategory(['nama' => 'Kategori Kosong']);
        Livewire::test(ListKategoris::class)->callTableAction('delete', $empty)->assertHasNoTableActionErrors();
        $this->assertDatabaseMissing('kategoris', ['id' => $empty->id]);
    }

    public function test_csv_valid_rows_bad_prices_unknown_categories_and_existing_products_are_reported(): void
    {
        $this->admin();
        $category = $this->category();
        $existing = app(AdminCatalog::class)->saveProduct(array_replace($this->input($category, 'Produk Lama'), ['aktif' => false, 'foto' => 'produk/lama.jpg']));
        $result = $this->csv("\xEF\xBB\xBFnama,harga,kategori\nProduk Lama,2500,Kategori Fiktif\nProduk Baru,0,Kategori Fiktif\nPecahan,1.5,Kategori Fiktif\nTak dikenal,100,Kategori Tidak Ada\nProduk Lama,3000,Kategori Fiktif\n");
        $this->assertSame([1, 2, 2], [$result['created'], $result['updated'], $result['skipped']]);
        $this->assertSame([4, 5], array_column($result['errors'], 'row'));
        $this->assertStringContainsString('bilangan bulat', $result['errors'][0]['reason']);
        $this->assertSame('Kategori tidak dikenal.', $result['errors'][1]['reason']);
        $this->assertSame(3000, $existing->fresh()->harga);
        $this->assertFalse($existing->fresh()->aktif);
        $this->assertSame('produk/lama.jpg', $existing->fresh()->foto);
        $this->assertDatabaseHas('produks', ['nama' => 'Produk Baru', 'harga' => 0, 'aktif' => true]);
        $this->assertSame(2, Produk::count());
        try {
            $this->csv("nama,jumlah\nX,2\n");
            $this->fail('Header tidak valid harus ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('csv', $exception->errors());
        }
    }

    public function test_seven_hundred_csv_rows_use_bounded_batch_queries(): void
    {
        $this->admin();
        $this->category();
        $content = "nama,harga,kategori\n";
        for ($index = 0; $index < 700; $index++) {
            $content .= 'Produk '.$index.','.($index + 1000).",Kategori Fiktif\n";
        }
        $queries = 0;
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            if (str_contains($query->sql, 'produks') || str_contains($query->sql, 'kategoris')) {
                $queries++;
            }
        });
        $result = $this->csv($content);
        $this->assertSame([700, 0, 0], [$result['created'], $result['updated'], $result['skipped']]);
        $this->assertLessThanOrEqual(25, $queries);
        $this->assertSame(700, Produk::count());
        $updated = $this->csv("nama,harga,kategori\nPRODUK 0,999,Kategori Fiktif\n");
        $this->assertSame(1, $updated['updated']);
        $this->assertSame(700, Produk::count());
        $this->assertDatabaseHas('produks', ['nama' => 'Produk 0', 'harga' => 999]);
    }

    public function test_csv_action_displays_counts_reasons_and_provides_a_downloadable_template(): void
    {
        Storage::fake('local');
        $this->admin();
        $this->category();
        Livewire::test(ListProduks::class)->assertDontSee('Unduh templat')
            ->mountAction('importProducts')->assertMountedActionModalSee(['Unduh template', route('admin.produk.template', ['format' => 'xlsx'])])
            ->assertDontSee('Unduh templat CSV');
        $file = UploadedFile::fake()->createWithContent('produk.csv', "nama,harga,kategori\nBarang Import,3500,Kategori Fiktif\nTidak Valid,-1,Kategori Fiktif\n");
        $component = Livewire::test(ListProduks::class)->callAction('importProducts', ['csv' => $file])->assertHasNoActionErrors()->assertNotified();
        $result = $component->get('importResult');
        $this->assertSame([1, 0, 1], [$result['created'], $result['updated'], $result['skipped']]);
        $this->assertSame(3, $result['errors'][0]['row']);
        $component->mountAction('importResult')
            ->assertMountedActionModalSee(['Dibuat: 1', 'Diperbarui: 0', 'Dilewati: 1', 'Baris yang dilewati'])
            ->assertMountedActionModalSeeHtml('<li>Baris 3: Harga tidak boleh negatif.</li>');
        $this->assertSame([], Storage::disk('local')->allFiles('admin-imports'));
        $this->get(route('admin.produk.template'))->assertDownload('templat-produk.csv')->assertStreamedContent("\xEF\xBB\xBFnama,harga,kategori\n");
        $invalid = UploadedFile::fake()->createWithContent('salah.csv', "nama,jumlah\nBarang,1\n");
        Livewire::test(ListProduks::class)->callAction('importProducts', ['csv' => $invalid])->assertHasActionErrors(['csv']);
    }

    public function test_toggle_and_filters_work_and_inactive_products_disappear_from_the_public_catalog(): void
    {
        $this->admin();
        $category = $this->category();
        $product = app(AdminCatalog::class)->saveProduct($this->input($category, 'Produk Eksklusif'));
        $this->assertSame(1, $this->get('/produk?q=Eksklusif')->assertOk()->viewData('products')->total());
        Livewire::test(ListProduks::class)->call('updateTableColumnState', 'aktif', (string) $product->id, false)->assertHasNoErrors();
        $this->assertFalse($product->fresh()->aktif);
        $this->assertSame(0, $this->get('/produk?q=Eksklusif')->assertOk()->viewData('products')->total());
        Livewire::test(ListProduks::class)->set('activeTab', 'semua')->filterTable('aktif', false)->assertCanSeeTableRecords([$product]);
        Livewire::test(ListProduks::class)->set('activeTab', 'semua')->filterTable('kategori_id', (string) $category->id)->searchTable('Eksklusif')->assertCanSeeTableRecords([$product]);
    }

    public function test_product_import_accepts_excel(): void
    {
        Storage::fake('local');
        $this->admin();
        $this->category();
        $this->get(route('admin.produk.template', ['format' => 'xlsx']))->assertDownload('templat-produk.xlsx');
        $file = tempnam(sys_get_temp_dir(), 'product-xlsx-');
        $writer = new Writer;
        $writer->openToFile($file);
        $writer->addRow(Row::fromValues(['nama', 'harga', 'kategori']));
        $writer->addRow(Row::fromValues(['Produk Excel', 3500, 'Kategori Fiktif']));
        $writer->close();

        try {
            $upload = UploadedFile::fake()->createWithContent('produk.xlsx', file_get_contents($file));
            Livewire::test(ListProduks::class)->callAction('importProducts', ['csv' => $upload])->assertHasNoActionErrors();
            $this->assertDatabaseHas('produks', ['nama' => 'Produk Excel', 'harga' => 3500]);
        } finally {
            unlink($file);
        }
    }

    public function test_members_and_guests_cannot_access_catalog_administration_or_import(): void
    {
        $this->get('/admin/produk')->assertRedirect('/login');
        $this->get('/admin/kategori')->assertRedirect('/login');
        $this->admin();
        $category = $this->category();
        $product = app(AdminCatalog::class)->saveProduct($this->input($category));
        $member = User::factory()->create(['role' => 'anggota', 'must_change_password' => false]);
        Anggota::factory()->create(['user_id' => $member->id]);
        $this->actingAs($member);
        foreach (['/admin/produk', '/admin/produk/create', '/admin/produk/'.$product->id.'/edit', '/admin/kategori', '/admin/kategori/create', '/admin/kategori/'.$category->id.'/edit', route('admin.produk.template')] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->expectException(HttpException::class);
        $this->csv("nama,harga,kategori\nX,1,Kategori Fiktif\n");
    }

    public function test_demo_admin_workflow_is_visible_to_both_demo_members(): void
    {
        $this->seed(CooperativeDemoSeeder::class);
        $admin = User::where('nip', CooperativeDemoSeeder::ADMIN_NIP)->firstOrFail();
        $first = User::where('nip', CooperativeDemoSeeder::ANGGOTA_NIP)->firstOrFail();
        $second = User::where('nip', CooperativeDemoSeeder::ANGGOTA_KEDUA_NIP)->firstOrFail();
        foreach ([$admin, $first, $second] as $user) {
            $user->update(['must_change_password' => false]);
        }
        $this->withSession(['captcha_answer' => 'ABC123', 'captcha_answer_created_at' => now()->timestamp])->post('/login', ['member_id' => $admin->nip, 'password' => CooperativeDemoSeeder::PASSWORD, 'captcha' => 'ABC123'])->assertRedirect('/admin');
        $kind = PinjamanJenis::where('kode', 'usipa')->firstOrFail();
        $loan = $first->anggota->pinjamans()->create(['pinjaman_jenis_id' => $kind->id, 'kode' => 'VERIFIKASI-DEMO', 'jumlah' => 12000000, 'tenor_bulan' => 12, 'bunga_persen_per_bulan' => 1, 'metode_bayar' => 'potong_gaji', 'status' => 'diajukan', 'tanggal_pengajuan' => today()]);
        $loans = app(AdminLoans::class);
        $this->approveLoan($loan);
        $this->actingAs($this->loanOfficer('kepala_unit', $loan->jenis));
        $loans->disburse($loan);
        $this->actingAs($this->loanOfficer('juru_bayar'));
        $loans->markPaid($loan, [$loan->angsurans()->firstOrFail()->id], today()->toDateString());
        $this->admin();
        $order = $first->anggota->pesanans()->where('status', 'baru')->firstOrFail();
        foreach (['diproses', 'siap', 'selesai'] as $target) {
            app(AdminOrders::class)->transition($order, $target);
        }
        $category = $this->category();
        app(AdminCatalog::class)->saveProduct($this->input($category, 'Produk Verifikasi Demo'));
        $this->assertSame(1, $this->csv("nama,harga,kategori\nProduk CSV Demo,6000,Kategori Fiktif\n")['created']);
        $dashboard = $this->actingAs($first)->get('/anggota')->assertOk();
        $this->assertSame(11000000, $dashboard->viewData('stats')['pinjaman'][0]['amount']);
        $this->get('/anggota/pinjaman/'.$loan->id)->assertOk()->assertSee('Rp 11.000.000');
        $this->get('/anggota/pesanan/'.$order->id)->assertOk()->assertSee('Selesai');
        $dashboard = $this->actingAs($second)->get('/anggota')->assertOk();
        $this->assertSame(800000, $dashboard->viewData('stats')['pinjaman'][0]['amount']);
        $this->get('/anggota/pinjaman/'.$second->anggota->pinjamans()->where('status', 'berjalan')->firstOrFail()->id)->assertOk();
        $this->get('/anggota/pinjaman/'.$loan->id)->assertNotFound();
        $this->get('/anggota/pesanan/'.$order->id)->assertNotFound();
    }

    public function test_product_form_photo_helper_text_and_without_photo_filter(): void
    {
        $this->admin();
        $category = $this->category();

        Livewire::test(CreateProduk::class)
            ->assertSee('JPG, PNG, atau WebP. Maksimal 2 MB.')
            ->assertSee('produk-image-live-status')
            ->assertSee('Pengunggahan selesai. Tekan Simpan untuk menyimpan.')
            ->fillForm($this->input($category, 'Produk Tanpa Foto Form'))
            ->call('create')
            ->assertHasNoFormErrors();

        $withoutPhotoNull = Produk::where('nama', 'Produk Tanpa Foto Form')->firstOrFail();
        $withoutPhotoEmpty = Produk::create(['nama' => 'Produk Foto Kosong', 'kategori_id' => $category->id, 'harga' => 2000, 'aktif' => true, 'foto' => '']);
        $withPhoto = Produk::create(['nama' => 'Produk Dengan Foto', 'kategori_id' => $category->id, 'harga' => 3000, 'aktif' => true, 'foto' => 'produk/contoh.jpg']);

        Livewire::test(ListProduks::class)
            ->set('activeTab', 'semua')
            ->filterTable('tanpa_foto')
            ->assertCanSeeTableRecords([$withoutPhotoNull, $withoutPhotoEmpty])
            ->assertCanNotSeeTableRecords([$withPhoto]);
    }

    public function test_product_description_is_optional_and_saved_from_admin_form(): void
    {
        $this->admin();
        $category = $this->category();
        $description = "Produk demo.\nUntuk kebutuhan harian.";

        Livewire::test(CreateProduk::class)
            ->assertSee('Jelaskan produk secara singkat: bahan, ukuran, atau keterangan lain.')
            ->fillForm(array_replace($this->input($category, 'Produk Dengan Deskripsi'), ['deskripsi' => $description]))
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Produk::where('nama', 'Produk Dengan Deskripsi')->firstOrFail();
        $this->assertSame($description, $product->deskripsi);

        Livewire::test(EditProduk::class, ['record' => (string) $product->id])
            ->fillForm(['deskripsi' => str_repeat('a', 2001)])
            ->call('save')
            ->assertHasFormErrors(['deskripsi']);

        Livewire::test(CreateProduk::class)
            ->fillForm($this->input($category, 'Produk Tanpa Deskripsi'))
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertNull(Produk::where('nama', 'Produk Tanpa Deskripsi')->firstOrFail()->deskripsi);
    }
}
