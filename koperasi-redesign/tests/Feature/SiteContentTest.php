<?php

namespace Tests\Feature;

use App\Filament\Pages\PengaturanSitus;
use App\Models\Anggota;
use App\Models\SiteSetting;
use App\Models\User;
use App\SiteContent;
use Filament\Forms\Components\FileUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SiteContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_use_defaults_when_settings_are_missing(): void
    {
        $response = $this->get('/')->assertOk()
            ->assertSee('Primkop Pullahta')
            ->assertSee('Jelajahi kategori')
            ->assertSee('Mengenal koperasi yang melayani anggota di lingkungan Pusdatin Kemhan.')
            ->assertSee('assets/images/hero/hero-utama.jpg')
            ->assertSee('data-member-count aria-hidden="true">0</span>', false);
        $response->assertSee('data-hero-slider', false)
            ->assertSeeInOrder(array_map(fn (string $path): string => '/assets/images/shared/'.$path, config('bundled_images.banners')));

        $this->get('/kontak')->assertOk()
            ->assertSee('Jalan RS Fatmawati Nomor 1')
            ->assertSee('href="https://maps.app.goo.gl/W6NsazYSRR4Tihu58"', false);
    }

    public function test_admin_settings_are_used_by_public_pages_as_escaped_plain_text(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);

        Livewire::actingAs($admin)->test(PengaturanSitus::class)
            ->assertSeeHtml('form="site-settings-form"')
            ->assertSeeHtml('id="site-settings-form" wire:submit="save"')
            ->set('data.about_history', '<b>Sejarah baru</b>')
            ->set('data.home_about_text', '<script>alert(1)</script>')
            ->set('data.contact_address', 'Alamat kantor baru')
            ->set('data.phone', '8899')
            ->set('data.map_url', 'https://maps.example.test/lokasi')
            ->call('save')
            ->assertHasNoErrors();

        $this->get('/')->assertOk()
            ->assertSee('Primkop Pullahta<br><span>Hankam</span>', false)
            ->assertSee('Jelajahi kategori')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('aria-label="0"', false);

        $this->get('/tentang-kami')->assertOk()
            ->assertSee('&lt;b&gt;Sejarah baru&lt;/b&gt;', false)
            ->assertDontSee('<b>Sejarah baru</b>', false);

        $this->get('/kontak')->assertOk()
            ->assertSee('Alamat kantor baru')
            ->assertSee('href="https://maps.example.test/lokasi"', false)
            ->assertSee('8899');
    }

    public function test_member_count_rounds_database_members_by_range_and_ignores_nonactive_members(): void
    {
        Anggota::factory()->count(20)->create(['status' => 'aktif']);
        Anggota::factory()->count(3)->create(['status' => 'pensiun']);
        $this->assertSame('20+', app(SiteContent::class)->memberCountLabel());
        Anggota::factory()->count(3)->create(['status' => 'aktif']);
        $this->assertSame('20+', app(SiteContent::class)->memberCountLabel());

        Anggota::query()->delete();
        Anggota::factory()->count(163)->create(['status' => 'aktif']);
        Anggota::factory()->create(['status' => 'keluar']);
        $this->assertSame('160+', app(SiteContent::class)->memberCountLabel());

        Anggota::query()->delete();
        Anggota::factory()->count(7)->create(['status' => 'aktif']);
        Anggota::factory()->create(['status' => 'pindah']);
        $this->assertSame('7', app(SiteContent::class)->memberCountLabel());

        Anggota::query()->delete();
        Anggota::factory()->create(['status' => 'pensiun']);
        Anggota::factory()->create(['status' => 'keluar']);
        Anggota::factory()->create(['status' => 'pindah']);
        $this->assertSame('0', app(SiteContent::class)->memberCountLabel());
    }

    public function test_unsupported_link_schemes_are_rejected(): void
    {
        $this->assertTrue(SiteContent::allowedLink('https://example.test/page'));
        $this->assertTrue(SiteContent::allowedLink('mailto:info@example.test'));
        $this->assertTrue(SiteContent::allowedLink('tel:1234'));
        $this->assertFalse(SiteContent::allowedLink('javascript:alert(1)'));
        $this->assertFalse(SiteContent::allowedLink('data:text/html,test'));

        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);
        Livewire::actingAs($admin)->test(PengaturanSitus::class)
            ->set('data.map_url', 'javascript:alert(1)')
            ->call('save')
            ->assertHasErrors(['data.map_url']);
    }

    public function test_only_admin_can_open_site_settings(): void
    {
        $member = User::factory()->create(['role' => 'anggota', 'must_change_password' => false]);

        $this->actingAs($member)->get('/admin/pengaturan-situs')->assertForbidden();
    }

    public function test_site_image_upload_rejects_svg_and_files_over_two_megabytes(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);

        Livewire::actingAs($admin)->test(PengaturanSitus::class)
            ->set('data.hero_images', [UploadedFile::fake()->create('bad.svg', 1, 'image/svg+xml')])
            ->call('save')
            ->assertHasErrors(['data.hero_images']);

        Livewire::actingAs($admin)->test(PengaturanSitus::class)
            ->set('data.hero_images', [UploadedFile::fake()->create('large.png', 2049, 'image/png')])
            ->call('save')
            ->assertHasErrors(['data.hero_images']);

        Livewire::actingAs($admin)->test(PengaturanSitus::class)
            ->set('data.hero_images', array_map(
                fn (int $index): UploadedFile => UploadedFile::fake()->image("slide-{$index}.png"),
                range(1, 6),
            ))
            ->call('save')
            ->assertHasErrors(['data.hero_images']);
    }

    public function test_empty_banner_settings_show_bundled_images_and_legacy_banner_stays_static(): void
    {
        SiteSetting::query()->create(['id' => 1, 'hero_images' => []]);

        $this->get('/')->assertOk()
            ->assertSee('assets/images/hero/hero-utama.jpg')
            ->assertSee('data-hero-slider', false);

        SiteSetting::query()->update([
            'hero_images' => null,
            'hero_image' => 'assets/images/hero/hero-utama.png',
        ]);

        $this->get('/')->assertOk()
            ->assertSee('assets/images/hero/hero-utama.png')
            ->assertDontSee('data-hero-slider', false);
    }

    public function test_admin_banner_image_order_is_used_and_missing_files_are_skipped(): void
    {
        Storage::fake('public');
        foreach (['first', 'second', 'third'] as $name) {
            Storage::disk('public')->put(
                "site-content/{$name}.png",
                UploadedFile::fake()->image("{$name}.png")->getContent(),
            );
        }

        SiteSetting::query()->create([
            'id' => 1,
            'hero_images' => [
                'site-content/third.png',
                'site-content/missing.png',
                'site-content/first.png',
                'site-content/second.png',
            ],
        ]);

        $response = $this->get('/')->assertOk()
            ->assertSeeInOrder([
                '/storage/site-content/third.png',
                '/storage/site-content/first.png',
                '/storage/site-content/second.png',
            ])
            ->assertDontSee('/storage/site-content/missing.png')
            ->assertSee('data-hero-slider', false)
            ->assertSee('data-hero-interval="5000"', false)
            ->assertSee('data-hero-slide-to="2"', false);
        $this->assertSame(3, preg_match_all('/data-hero-slide(?=\s|>)/', $response->getContent()));
    }

    public function test_a_single_saved_banner_image_is_static_without_controls(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put(
            'site-content/only.png',
            UploadedFile::fake()->image('only.png')->getContent(),
        );
        SiteSetting::query()->create(['id' => 1, 'hero_images' => ['site-content/only.png']]);

        $this->get('/')->assertOk()
            ->assertSee('/storage/site-content/only.png')
            ->assertDontSee('data-hero-slider', false)
            ->assertDontSee('data-hero-slide-to', false);
    }

    public function test_admin_can_save_banner_uploads_in_the_selected_order(): void
    {
        Storage::fake('public');
        SiteSetting::query()->create(['id' => 1, 'hero_images' => ['assets/images/hero/hero-utama.jpg']]);
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);

        Livewire::actingAs($admin)->test(PengaturanSitus::class)
            ->assertFormFieldExists('hero_images', form: 'form', checkFieldUsing: fn (FileUpload $upload): bool => $upload->shouldAppendFiles()
                && $upload->getMaxParallelUploads() === 1
                && $upload->isReorderable())
            ->set('data.hero_images', [
                UploadedFile::fake()->image('first.png', 10, 10),
                UploadedFile::fake()->image('second.png', 20, 20),
                UploadedFile::fake()->image('third.png', 30, 30),
            ])
            ->call('save')
            ->assertHasNoErrors();

        $savedImages = SiteSetting::query()->findOrFail(1)->hero_images;
        $this->assertCount(4, $savedImages);
        $this->assertSame('assets/images/hero/hero-utama.jpg', $savedImages[0]);
        $this->assertSame([10, 20, 30], array_map(
            fn (string $path): int => getimagesizefromstring(Storage::disk('public')->get($path))[0],
            array_slice($savedImages, 1),
        ));

        $response = $this->get('/')->assertOk()
            ->assertSeeInOrder([
                'class="hero__slide is-active"',
                $savedImages[0],
                ...array_map(fn (string $path): string => '/storage/'.$path, array_slice($savedImages, 1)),
            ], false);
        $this->assertSame(4, preg_match_all('/data-hero-slide(?=\s|>)/', $response->getContent()));
    }
}
