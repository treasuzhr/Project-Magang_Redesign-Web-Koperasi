<?php

namespace Tests\Feature;

use App\Models\Anggota;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_cart_loads_only_requested_active_products_from_server(): void
    {
        $product = Produk::create(['nama' => 'Produk contoh', 'harga' => 750, 'aktif' => true]);
        $inactive = Produk::create(['nama' => 'Tidak aktif', 'harga' => 100, 'aktif' => false]);
        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['must_change_password' => false])->id]);
        $this->actingAs($member->user)->get('/keranjang')->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
            ->assertSee('Keranjang')->assertSee('data-products-url=', false)->assertDontSee('Produk contoh');
        $this->getJson('/keranjang/produk?'.http_build_query(['ids' => [$product->id, $inactive->id, 99999]]))->assertOk()
            ->assertJsonCount(1, 'products')->assertJsonPath('products.0.id', $product->id)->assertJsonPath('products.0.price', 750);
        $product->update(['harga' => 900]);
        $this->getJson('/keranjang/produk?ids[]='.$product->id)->assertOk()->assertJsonPath('products.0.price', 900);
        $this->getJson('/keranjang/produk?ids[]=slug-lama')->assertUnprocessable();
    }

    public function test_empty_cart_shell_has_no_embedded_catalog(): void
    {
        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['must_change_password' => false])->id]);
        $this->actingAs($member->user)->get('/keranjang')->assertOk()
            ->assertSee('Keranjang masih kosong')->assertDontSee('data-cart-item ', false);
    }

    public function test_after_logout_public_pages_hide_cart_and_cart_requests_require_a_member(): void
    {
        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['must_change_password' => false])->id]);
        $product = Produk::create(['nama' => 'Produk uji keranjang', 'harga' => 750, 'aktif' => true]);
        $publicPages = ['/', '/produk', '/tentang-kami', '/berita', '/kontak'];

        $this->actingAs($member->user);
        foreach ($publicPages as $path) {
            $this->get($path)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
                ->assertSeeHtml('data-member-cart="active"')->assertSeeHtml('class="cart-link"');
        }
        $this->getJson('/keranjang/produk?ids[]='.$product->id)->assertOk()->assertHeaderContains('Cache-Control', 'no-store');

        $this->withSession(['_token' => 'token-sebelum-keluar', 'cart.pending_addition' => ['id' => $product->id, 'qty' => 2]])
            ->post('/logout')->assertRedirect('/')->assertSessionMissing('cart.pending_addition')
            ->assertHeaderContains('Cache-Control', 'no-store');
        $this->assertGuest();
        $this->assertNotSame('token-sebelum-keluar', session()->token());
        foreach ($publicPages as $path) {
            $this->get($path)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
                ->assertSeeHtml('data-member-cart="inactive"')->assertDontSeeHtml('class="cart-link"');
        }
        $this->get('/keranjang')->assertRedirect('/login')->assertHeaderContains('Cache-Control', 'no-store')
            ->assertDontSeeHtml('data-shopping-cart');
        $this->getJson('/keranjang/produk?ids[]='.$product->id)->assertUnauthorized()->assertJsonMissingPath('products');
    }

    public function test_guest_adding_product_is_redirected_to_login_with_product_queued_for_cart(): void
    {
        $product = Produk::create(['nama' => 'Produk pilihan', 'harga' => 1250, 'aktif' => true, 'stok' => 10]);

        $this->from('/produk')->post('/keranjang/tambah', ['product_id' => $product->id, 'quantity' => 2])
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'Silakan masuk untuk menambahkan pesanan ke keranjang.')
            ->assertSessionMissing('url.intended')
            ->assertSessionMissing('checkout.return_to_cart')
            ->assertSessionHas('cart.pending_addition', ['id' => $product->id, 'qty' => 2]);

        $this->get('/login')->assertOk()->assertSee('Silakan masuk untuk menambahkan pesanan ke keranjang.');
    }

    public function test_pending_guest_product_is_exposed_once_to_authenticated_member_cart(): void
    {
        $product = Produk::create(['nama' => 'Produk pilihan', 'harga' => 1250, 'aktif' => true, 'stok' => 10]);
        $member = Anggota::factory()->create(['user_id' => User::factory()->create(['must_change_password' => false])->id]);
        $pending = ['id' => $product->id, 'qty' => 3];

        $this->actingAs($member->user)->withSession(['cart.pending_addition' => $pending])
            ->get('/keranjang')->assertOk()
            ->assertSee('data-pending-product-id="'.$product->id.'"', false)
            ->assertSee('data-pending-product-quantity="3"', false)
            ->assertSessionMissing('cart.pending_addition');
    }

    public function test_guest_cannot_queue_unavailable_products_or_invalid_quantities(): void
    {
        $inactive = Produk::create(['nama' => 'Tidak tersedia', 'harga' => 100, 'aktif' => false]);

        $this->post('/keranjang/tambah', ['product_id' => $inactive->id, 'quantity' => 1])->assertNotFound();
        $this->from('/produk')->post('/keranjang/tambah', ['product_id' => 99, 'quantity' => 1])->assertNotFound();
        $this->from('/produk')->post('/keranjang/tambah', ['product_id' => $inactive->id, 'quantity' => 0])
            ->assertRedirect('/produk')->assertSessionHasErrors(['quantity']);
    }
}
