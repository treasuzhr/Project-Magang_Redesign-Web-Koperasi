<?php

namespace Tests\Feature;

use App\Filament\Pages\PengaturanSitus;
use App\Models\Anggota;
use App\Models\User;
use App\SiteContent;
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
        $this->get('/')->assertOk()
            ->assertSee('Primkop Pullahta')
            ->assertSee('Jelajahi kategori')
            ->assertSee('data-member-count aria-hidden="true">0</span>', false);

        $this->get('/kontak')->assertOk()
            ->assertSee('Jalan RS Fatmawati Nomor 1')
            ->assertSee('href="https://maps.app.goo.gl/W6NsazYSRR4Tihu58"', false);
    }

    public function test_admin_settings_are_used_by_public_pages_as_escaped_plain_text(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'must_change_password' => false]);

        Livewire::actingAs($admin)->test(PengaturanSitus::class)
            ->set('data.hero_title', '<script>alert(1)</script>')
            ->set('data.hero_text', "Baris satu\nBaris dua")
            ->set('data.about_history', '<b>Sejarah baru</b>')
            ->set('data.contact_address', 'Alamat kantor baru')
            ->set('data.phone', '8899')
            ->set('data.map_url', 'https://maps.example.test/lokasi')
            ->set('data.member_count_override', 163)
            ->call('save')
            ->assertHasNoErrors();

        $this->get('/')->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('aria-label="160+"', false)
            ->assertSee('Baris satu');

        $this->get('/tentang-kami')->assertOk()
            ->assertSee('&lt;b&gt;Sejarah baru&lt;/b&gt;', false)
            ->assertDontSee('<b>Sejarah baru</b>', false);

        $this->get('/kontak')->assertOk()
            ->assertSee('Alamat kantor baru')
            ->assertSee('href="https://maps.example.test/lokasi"', false)
            ->assertSee('8899');
    }

    public function test_member_count_rounds_active_members_down_and_allows_small_counts(): void
    {
        $this->assertSame('160+', app(SiteContent::class)->memberCountLabel(['member_count_override' => 163]));
        $this->assertSame('170+', app(SiteContent::class)->memberCountLabel(['member_count_override' => 170]));
        $this->assertSame('9', app(SiteContent::class)->memberCountLabel(['member_count_override' => 9]));

        Anggota::factory()->create(['status' => 'aktif']);
        Anggota::factory()->create(['status' => 'pensiun']);
        $this->assertSame('1', app(SiteContent::class)->memberCountLabel(['member_count_override' => null]));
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
            ->set('data.hero_button_url', 'javascript:alert(1)')
            ->call('save')
            ->assertHasErrors(['data.hero_button_url']);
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
            ->set('data.hero_image', UploadedFile::fake()->create('bad.svg', 1, 'image/svg+xml'))
            ->call('save')
            ->assertHasErrors(['data.hero_image']);

        Livewire::actingAs($admin)->test(PengaturanSitus::class)
            ->set('data.hero_image', UploadedFile::fake()->create('large.png', 2049, 'image/png'))
            ->call('save')
            ->assertHasErrors(['data.hero_image']);
    }
}
