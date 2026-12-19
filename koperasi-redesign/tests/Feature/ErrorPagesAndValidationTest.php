<?php

namespace Tests\Feature;

use App\Filament\Resources\Anggotas\Pages\CreateAnggota;
use App\Filament\Resources\Anggotas\Pages\ListAnggotas;
use App\Models\Kategori;
use App\Models\Produk;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tests\TestCase;

class ErrorPagesAndValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Route::get('/__test-errors/{status}', fn (int $status) => abort($status));
        Route::get('/admin/__test-errors/{status}', fn (int $status) => abort($status));
    }

    public function test_public_error_pages_preserve_status_and_show_safe_indonesian_copy(): void
    {
        $pages = [
            403 => ['Akses ditolak', 'Anda tidak memiliki izin untuk membuka halaman ini.'],
            404 => ['Halaman tidak ditemukan', 'Halaman yang Anda cari belum tersedia'],
            419 => ['Sesi Anda sudah berakhir', 'Silakan masuk kembali untuk melanjutkan.'],
            429 => ['Mohon tunggu sebentar', 'Ada terlalu banyak permintaan'],
            500 => ['Terjadi kendala', 'Maaf, halaman ini belum dapat ditampilkan.'],
            503 => ['Layanan sedang diperbarui', 'Kami sedang menyiapkan layanan'],
        ];

        foreach ($pages as $status => [$heading, $message]) {
            $response = $this->get('/__test-errors/'.$status)->assertStatus($status)
                ->assertSee($heading)
                ->assertSee($message)
                ->assertSee('Kembali ke beranda')
                ->assertSee('site-header')
                ->assertSee('site-footer')
                ->assertDontSee('Symfony\Component')
                ->assertDontSee('Stack trace');

            if ($status === 419) {
                $this->assertStringContainsString(
                    '<a class="button button--secondary" href="'.route('login').'">Masuk</a>',
                    $response->getContent(),
                );
            } else {
                $this->assertStringNotContainsString(
                    '<a class="button button--secondary" href="'.route('login').'">Masuk</a>',
                    $response->getContent(),
                );
            }
        }
    }

    public function test_filament_error_responses_keep_the_default_rendering(): void
    {
        $this->get('/admin/__test-errors/503')->assertStatus(503)
            ->assertDontSee('Layanan sedang diperbarui')
            ->assertDontSee('Kembali ke beranda');
    }

    public function test_public_news_and_catalog_show_friendly_empty_results(): void
    {
        config(['news.articles' => []]);
        $category = Kategori::create(['nama' => 'Kategori Uji', 'slug' => 'kategori-uji']);
        Produk::create(['nama' => 'Produk Uji', 'harga' => 1000, 'kategori_id' => $category->id, 'aktif' => true]);
        $this->get('/berita')->assertOk()
            ->assertSee('Belum ada berita yang dipublikasikan')
            ->assertSee('Silakan kembali lagi nanti.');
        $this->get('/produk?q=hasil-yang-tidak-ada')->assertOk()
            ->assertSee('Produk tidak ditemukan')
            ->assertSee('Coba kata kunci lain atau longgarkan filter pencarian.');
    }

    public function test_validation_messages_are_indonesian_for_public_login_and_admin_forms(): void
    {
        app()->setLocale('id');
        $required = Validator::make([], ['nama' => ['required']])->errors()->first('nama');
        $email = Validator::make(['email' => 'bukan-email'], ['email' => ['email']])->errors()->first('email');
        $this->assertSame('nama wajib diisi.', $required);
        $this->assertSame('alamat email harus berupa alamat email yang valid.', $email);

        $this->from('/login')->post('/login', [])->assertRedirect('/login')
            ->assertSessionHasErrors(['member_id' => 'Username wajib diisi.', 'password' => 'Password wajib diisi.', 'captcha' => 'Kode verifikasi wajib diisi.']);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        $this->actingAs($admin);

        Livewire::test(CreateAnggota::class)
            ->call('create')
            ->assertHasFormErrors(['nama' => 'required'])
            ->assertSee('wajib diisi');

        Livewire::test(ListAnggotas::class)
            ->assertSee('Coba ubah kata pencarian atau filter status.');
    }
}
