<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\PublicImageUrl;
use Database\Seeders\KategoriSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KategoriSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_seeded_category_uses_its_bundled_photo(): void
    {
        $this->seed(KategoriSeeder::class);

        $photos = [
            'atk-perlengkapan-kantor' => 'ATK & Perlengkapan Kantor.jpg',
            'kebersihan-rumah' => 'deterjen.png',
            'perawatan-diri' => 'Perawatan Diri.jpeg',
            'kesehatan-obat-obatan' => 'Kesehatan & Obat-obatan.jpg',
            'sembako' => 'sembako.png',
            'minuman-susu' => 'minuman.png',
            'makanan-camilan' => 'snack.png',
            'pakaian-perlengkapan-rumah' => 'Pakaian & Perlengkapan Rumah.jpg',
        ];

        foreach ($photos as $slug => $filename) {
            $this->assertDatabaseHas('kategoris', [
                'slug' => $slug,
                'foto' => 'assets/images/categories/'.$filename,
            ]);
        }

        foreach (Kategori::all() as $category) {
            $photo = 'assets/images/shared/'.config('bundled_images.categories')[$category->slug];
            $this->assertSame(asset($photo), app(PublicImageUrl::class)->resolve($category->foto));
        }
        $this->assertDatabaseCount('kategoris', count($photos));
    }

    public function test_reseeding_fills_empty_photos_and_preserves_other_category_data(): void
    {
        $withoutPhoto = Kategori::create(['slug' => 'perawatan-diri', 'nama' => 'Perawatan Diri Uji', 'foto' => null]);
        $emptyPhoto = Kategori::create(['slug' => 'sembako', 'nama' => 'Sembako Uji', 'foto' => '']);
        $uploadedPhoto = Kategori::create(['slug' => 'minuman-susu', 'nama' => 'Minuman Uji', 'foto' => 'kategori/unggahan-uji.jpg']);
        $other = Kategori::create(['slug' => 'kategori-uji-lain', 'nama' => 'Kategori Uji Lain', 'foto' => null]);

        $this->seed(KategoriSeeder::class);
        $this->seed(KategoriSeeder::class);

        $this->assertSame('assets/images/categories/Perawatan Diri.jpeg', $withoutPhoto->refresh()->getRawOriginal('foto'));
        $this->assertSame('Perawatan Diri Uji', $withoutPhoto->nama);
        $this->assertSame('assets/images/categories/sembako.png', $emptyPhoto->refresh()->getRawOriginal('foto'));
        $this->assertSame('kategori/unggahan-uji.jpg', $uploadedPhoto->refresh()->foto);
        $this->assertSame('Minuman Uji', $uploadedPhoto->nama);
        $this->assertNull($other->refresh()->foto);
        $this->assertDatabaseCount('kategoris', count(config('product_categories')) + 1);
    }
}
