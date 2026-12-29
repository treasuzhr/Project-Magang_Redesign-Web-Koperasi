<?php

namespace Tests\Feature;

use App\Models\Anggota;
use App\Models\Kategori;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (config('product_categories') as $category) {
            Kategori::create(['nama' => $category['name'], 'slug' => $category['slug']]);
        }
        foreach (config('product_catalog.samples') as $product) {
            Produk::create(['nama' => $product['name'], 'harga' => $product['price'], 'kategori_id' => Kategori::where('slug', $product['category'])->value('id'), 'aktif' => true, 'stok' => 10]);
        }
    }

    public function test_public_footers_link_directly_to_the_product_catalog(): void
    {
        foreach (['home', 'about', 'products.index', 'news.index', 'contact'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee('<footer class="site-footer"', false)
                ->assertSee('<a href="'.route('products.index').'">Produk</a>', false)
                ->assertDontSee('Kategori Produk');
        }

        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['must_change_password' => false])->id]);
        $this->actingAs($member->user)->get(route('cart.index'))->assertOk()
            ->assertSee('<footer class="site-footer"', false)
            ->assertSee('<a href="'.route('products.index').'">Produk</a>', false)
            ->assertDontSee('Kategori Produk');
    }

    public function test_categories_use_database_names_counts_and_numeric_product_ids(): void
    {
        $category = Kategori::first();
        $category->update(['nama' => 'Kategori dari database']);
        $this->get('/')->assertOk()->assertSee('Kategori dari database')->assertSee('6 produk');
        $product = Produk::first();
        $this->get('/produk')->assertOk()->assertSee('data-product-id="'.$product->id.'"', false);
        Produk::create(['nama' => 'Rahasia nonaktif', 'harga' => 1, 'aktif' => false]);
        $this->get('/produk')->assertOk()->assertDontSee('Rahasia nonaktif');
        $this->get('/produk?category=tidak-dikenal')->assertOk()->assertSee('Produk tidak ditemukan');
    }

    public function test_homepage_displays_all_eight_categories_in_a_showcase(): void
    {
        $this->seedNewsArticles(config('news.articles'));
        $response = $this->get('/');

        $response->assertOk()
            ->assertSeeInOrder([
                'ATK &amp; Perlengkapan Kantor',
                'Kebersihan Rumah',
                'Perawatan Diri',
                'Kesehatan &amp; Obat-obatan',
                'Sembako',
                'Minuman &amp; Susu',
                'Makanan &amp; Camilan',
                'Pakaian &amp; Perlengkapan Rumah',
            ], false)
            ->assertDontSee('Rokok')
            ->assertSee('Produk')
            ->assertDontSee('class="nav-search"', false)
            ->assertSee('href="'.route('products.index').'"', false)
            ->assertSee('data-category-showcase', false)
            ->assertSee('role="tablist"', false)
            ->assertSee('data-category-segment="7"', false)
            ->assertDontSee('data-category-segment="8"', false)
            ->assertSee(' / 08', false)
            ->assertSee('data-category-mobile-link', false)
            ->assertSee('category-showcase__preview')
            ->assertDontSee('Arahkan kursor ke kategori untuk melihat pratinjaunya.')
            ->assertDontSee('data-scroll-statement', false)
            ->assertDontSee('Gulir untuk mengenal Primkop')
            ->assertDontSee('Gulir untuk melihat apa saja yang bisa Anda lakukan sebagai anggota.')
            ->assertDontSee('home-about__seal', false)
            ->assertDontSee('data-count-up', false)
            ->assertSee('id="layanan-anggota"', false)
            ->assertSee('Satu situs,', false)
            ->assertSee('Simpanan yang bisa Anda pantau')
            ->assertSee('Pinjaman dengan simulasi di depan')
            ->assertSee('SHU dari tahun ke tahun')
            ->assertSee('Belanja dari meja kerja')
            ->assertSee('id="home-about-title"', false)
            ->assertSee('id="news-title"', false)
            ->assertSee('home-news-feature')
            ->assertSee('home-news-feature__latest')
            ->assertDontSee('menit baca')
            ->assertSee('home-news-list')
            ->assertDontSee('Kembali ke atas')
            ->assertSee('Sudah jadi anggota?')
            ->assertSee('anggota aktif')
            ->assertDontSee('200+')
            ->assertSee(asset('images/demo/placeholder.png'))
            ->assertDontSee('category-card__image--placeholder')
            ->assertDontSee('Gambar kategori belum tersedia');

        $this->assertSame(4, substr_count($response->getContent(), 'class="service-card service-card--'));
        $response->assertDontSee('class="nav-link" href="'.route('home').'#kontak"', false);
    }

    public function test_catalog_displays_all_fifteen_supplied_products_and_preserves_codes(): void
    {
        $response = $this->get('/produk');
        $response->assertOk()
            ->assertSee('Adem Sari Chingku')
            ->assertSee('Dettol Refil Body Wash Fresh 410 ML')
            ->assertSee('Amplop Coklat A3')
            ->assertSee('Amplop Coklat A4')
            ->assertSee('Amplop Paperline 104(K)')
            ->assertSee('Amplop Paperline 90(B)')
            ->assertSee('Rp 36.000')
            ->assertSee('Rp 750')
            ->assertDontSee('Data produk belum terhubung.')
            ->assertDontSee('Titip Barang')
            ->assertDontSee('Mode data contoh');
        $this->assertSame(15, substr_count($response->getContent(), 'data-product-card '));
        $this->assertSame(15, $response->viewData('products')->total());
        $this->assertSame('ADEM SARI CHINGKU', $response->viewData('products')->first()['name']);
        $this->assertSame('DETTOL REFIL BODY WASH FRESH 410 ML', config('product_catalog.samples.0.name'));
        $this->assertSame(36000, config('product_catalog.samples.0.price'));
        $this->assertNull(config('product_catalog.samples.2.category'));
    }

    public function test_public_categories_and_products_use_database_images_and_missing_files_use_placeholder(): void
    {
        Storage::fake('public');
        $category = Kategori::firstOrFail();
        $categoryPath = UploadedFile::fake()->image('kategori.png')->storeAs('kategori', 'kategori.png', 'public');
        $productPath = UploadedFile::fake()->image('produk.png')->storeAs('produk', 'produk.png', 'public');
        $category->update(['foto' => $categoryPath]);
        $product = Produk::firstOrFail();
        $product->update(['foto' => $productPath]);

        $this->get('/')
            ->assertOk()
            ->assertSee(Storage::disk('public')->url($categoryPath), false);
        $this->get('/produk')
            ->assertOk()
            ->assertSee(Storage::disk('public')->url($productPath), false);

        $category->update(['foto' => 'kategori/file-hilang.png']);
        $product->update(['foto' => 'produk/file-hilang.png']);
        $this->get('/')->assertOk()->assertSee(asset('images/demo/placeholder.png'), false);
        $this->get('/produk')->assertOk()->assertSee(asset('images/demo/placeholder.png'), false);
    }

    public function test_legacy_category_links_and_filter_names_still_work(): void
    {
        $response = $this->get('/produk?q=amplop&category=atk-perlengkapan-kantor&min_price=10000&max_price=50000&sort=price_asc&view=list');
        $response->assertOk()->assertSee('value="amplop"', false)->assertSee('pc-product-grid is-list');
        $this->assertSame(2, $response->viewData('products')->total());
        $this->assertEquals(['min' => '10000', 'max' => '50000', 'kategori' => 'atk-perlengkapan-kantor'], array_intersect_key($response->viewData('filters'), array_flip(['min', 'max', 'kategori'])));
    }

    public function test_search_category_price_and_sort_can_be_combined(): void
    {
        $response = $this->get('/produk?q=agar&kategori=makanan-camilan&min=5.000&max=6000&urut=price_desc&tampilan=list');
        $response->assertOk()->assertSee('value="agar"', false)->assertSee('pc-product-grid is-list');
        $this->assertSame(4, $response->viewData('products')->total());
        $this->assertSame(6000, $response->viewData('products')->first()['price']);
        $this->assertSame('5000', $response->viewData('filters')['min']);
        $this->assertSame(6, $response->viewData('categoryCounts')['atk-perlengkapan-kantor']);
        $this->assertSame(15, $response->viewData('sourceTotal'));
    }

    public function test_catalog_sorts_names_and_integer_prices(): void
    {
        foreach (['name_asc' => 'ADEM SARI CHINGKU', 'name_desc' => 'GARNIER COLOUR RAMBUT', 'price_asc' => 'AMPLOP COKLAT A4', 'price_desc' => 'DETTOL REFIL BODY WASH FRESH 410 ML'] as $sort => $expected) {
            $response = $this->get('/produk?urut='.$sort);
            $response->assertOk();
            $this->assertSame($expected, $response->viewData('products')->first()['name']);
        }
    }

    public function test_empty_search_is_distinct_from_an_unavailable_source(): void
    {
        $this->get('/produk?q=tidak-ada-produk-ini')->assertOk()
            ->assertSee('Produk tidak ditemukan')
            ->assertSee('Atur ulang filter')
            ->assertDontSee('Katalog sedang disiapkan');
        Produk::query()->delete();
        $this->get('/produk')->assertOk()->assertSee('Katalog sedang disiapkan')->assertDontSee('Produk tidak ditemukan');
    }

    public function test_invalid_price_range_keeps_inputs_and_shows_a_specific_error(): void
    {
        $this->get('/produk?q=agar&min=50000&max=10000')->assertStatus(422)
            ->assertSee('Harga minimum tidak boleh lebih besar dari harga maksimum.')
            ->assertSee('value="50000"', false)->assertSee('value="10000"', false)->assertSee('value="agar"', false);
        $this->getJson('/produk?min=-1&max=abc')->assertStatus(422)->assertJsonPath('invalid', true);
        $this->get('/produk?kategori[]=sembako&q[]=agar')->assertStatus(422);
    }

    public function test_pagination_keeps_query_filters_and_supports_partial_rendering(): void
    {
        config(['product_catalog.per_page' => 6]);
        $response = $this->get('/produk?min=1000&urut=price_asc&page=2');
        $response->assertOk()->assertSee('pc-pagination')->assertSee('page=3', false);
        $this->assertCount(6, $response->viewData('products'));
        $this->assertSame(14, $response->viewData('products')->total());
        $this->assertStringContainsString('min=1000', $response->viewData('products')->nextPageUrl());
        $this->get('/produk?page=99')->assertNotFound();
        $partial = $this->getJson('/produk?min=1000&urut=price_asc&page=2');
        $partial->assertOk()->assertJsonStructure(['html', 'url', 'invalid'])->assertJsonPath('invalid', false);
        $this->assertSame(6, substr_count($partial->json('html'), 'data-product-card '));
        $this->assertStringNotContainsString('<html', $partial->json('html'));
        $this->assertStringContainsString('page=2', $partial->json('url'));
        $this->assertStringContainsString('urut=price_asc', $response->viewData('products')->previousPageUrl());
        config(['product_catalog.per_page' => 1]);
        $this->get('/produk?min=1000&urut=price_asc&page=7')->assertOk()
            ->assertSee('&hellip;', false)->assertSee('Sebelumnya')->assertSee('Berikutnya');

    }

    public function test_catalog_navigation_and_json_fragments_use_distinct_cache_variants(): void
    {
        config(['product_catalog.per_page' => 6]);
        $url = '/produk?urut=name_asc&tampilan=grid&page=2';

        $fragment = $this->getJson($url, ['X-Requested-With' => 'XMLHttpRequest']);
        $fragment->assertOk()
            ->assertHeaderContains('Content-Type', 'application/json')
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertJsonPath('url', url($url));

        $navigation = $this->get($url, ['Accept' => 'text/html']);
        $navigation->assertOk()
            ->assertHeaderContains('Content-Type', 'text/html')
            ->assertViewIs('products.index');

        foreach ([$fragment, $navigation] as $response) {
            foreach (['Accept', 'X-Requested-With', 'X-PJAX'] as $header) {
                $this->assertContains($header, $response->baseResponse->getVary());
            }
        }
    }

    public function test_example_label_is_hidden_in_every_environment(): void
    {
        $this->app->instance('env', 'local');
        $this->get('/produk')->assertOk()->assertDontSee('Mode data contoh');
        $this->app->instance('env', 'production');
        $this->get('/produk')->assertOk()->assertDontSee('Mode data contoh');
    }

    public function test_product_detail_displays_active_product_placeholder_and_up_to_four_related_products(): void
    {
        Storage::fake('public');
        $product = Produk::where('nama', 'DETTOL REFIL BODY WASH FRESH 410 ML')->firstOrFail();
        $category = $product->kategori;

        foreach (['Sabun Batang A', 'Sabun Batang B', 'Sabun Batang C', 'Sabun Batang D'] as $extra) {
            Produk::create(['nama' => $extra, 'harga' => 8000, 'kategori_id' => $category->id, 'aktif' => true]);
        }
        Produk::create(['nama' => 'Sabun Nonaktif Terkait', 'harga' => 9000, 'kategori_id' => $category->id, 'aktif' => false]);

        $url = '/produk/'.$product->id.'-'.Str::slug($product->nama);
        $response = $this->get($url);

        $response->assertOk()
            ->assertSee('Beranda')
            ->assertSee('Produk')
            ->assertSee('href="'.route('products.index', ['kategori' => $category->slug]).'"', false)
            ->assertSee('Dettol Refil Body Wash Fresh 410 ML')
            ->assertSee('Rp 36.000')
            ->assertDontSee('Sabun dan kebutuhan perawatan diri')
            ->assertDontSee('Pembayaran dikonfirmasi saat pengambilan')
            ->assertDontSee('Produk unit toko Def.MART Primkop Pullahta Hankam')
            ->assertSee('<h2 id="related-products-title">Produk <span>terkait</span></h2>', false)
            ->assertSee(asset('images/demo/placeholder.png'), false)
            ->assertDontSee('Sabun Nonaktif Terkait');

        $this->assertMatchesRegularExpression('/<a\b[^>]*\baria-current="page"\s*>Produk<\/a>/', $response->getContent());

        $related = $response->viewData('relatedProducts');
        $this->assertCount(4, $related);
        $this->assertFalse($related->contains('id', $product->id));
        $this->assertTrue($related->every(fn (array $item): bool => $item['category'] === $category->slug));

        $stored = UploadedFile::fake()->image('dettol.png')->storeAs('produk', 'dettol.png', 'public');
        $product->update(['foto' => $stored]);
        $this->get($url)->assertOk()->assertSee(Storage::disk('public')->url($stored), false);

        $product->update(['foto' => 'produk/hilang.png']);
        $this->get($url)->assertOk()->assertSee(asset('images/demo/placeholder.png'), false);
    }

    public function test_product_detail_returns_not_found_for_missing_or_inactive_products(): void
    {
        $inactive = Produk::create(['nama' => 'Produk Tidak Aktif Detail', 'harga' => 5000, 'aktif' => false]);

        $this->get('/produk/tidak-valid')->assertNotFound();
        $this->get('/produk/999999-produk-hilang')->assertNotFound();
        $this->get('/produk/'.$inactive->id.'-'.Str::slug($inactive->nama))->assertNotFound();
    }

    public function test_product_detail_shows_escaped_description_with_preserved_line_breaks_and_hides_empty_description(): void
    {
        $product = Produk::where('nama', 'DETTOL REFIL BODY WASH FRESH 410 ML')->firstOrFail();
        $description = "Produk demo.\nBaris kedua <script>alert('x')</script>";
        $product->update(['deskripsi' => $description]);
        $url = route('products.show', $product->id.'-'.Str::slug($product->nama));

        $response = $this->get($url);
        $response->assertOk()
            ->assertSee('Produk demo.', false)
            ->assertSee('Baris kedua &lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;', false)
            ->assertDontSee("<script>alert('x')</script>", false);
        $normalizedContent = preg_replace('/\s+/', ' ', $response->getContent());
        $this->assertStringContainsString(
            '<p>Produk demo.<br /> Baris kedua &lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;</p>',
            $normalizedContent,
        );

        $product->update(['deskripsi' => null]);
        $this->get($url)->assertOk()
            ->assertDontSee('Produk demo.', false)
            ->assertDontSee('Baris kedua', false)
            ->assertDontSee('class="pd-description"', false)
            ->assertDontSee('Pembayaran dikonfirmasi saat pengambilan')
            ->assertDontSee('Produk unit toko Def.MART Primkop Pullahta Hankam');
    }

    public function test_catalog_cards_link_to_detail_and_guest_detail_add_to_cart_redirects_to_login(): void
    {
        $product = Produk::where('nama', 'DETTOL REFIL BODY WASH FRESH 410 ML')->firstOrFail();
        $detailUrl = route('products.show', $product->id.'-'.Str::slug($product->nama));

        $this->get('/produk')->assertOk()
            ->assertSee('href="'.$detailUrl.'"', false)
            ->assertSee('data-add-product', false);

        $this->get($detailUrl)->assertOk()
            ->assertSee('action="'.route('cart.add-for-guest').'"', false)
            ->assertSee('Tambah ke keranjang');

        $this->from($detailUrl)->post(route('cart.add-for-guest'), ['product_id' => $product->id, 'quantity' => 1])
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'Silakan masuk untuk menambahkan pesanan ke keranjang.')
            ->assertSessionHas('cart.pending_addition', ['id' => $product->id, 'qty' => 1]);
    }
}
