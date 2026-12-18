<?php

namespace Database\Seeders;

use App\Models\Kategori;
use App\PublicImageUrl;
use Illuminate\Database\Seeder;

class KategoriSeeder extends Seeder
{
    private const BUNDLED_PHOTOS = [
        'atk-perlengkapan-kantor' => 'ATK & Perlengkapan Kantor.jpg',
        'kebersihan-rumah' => 'deterjen.png',
        'perawatan-diri' => 'Perawatan Diri.jpeg',
        'kesehatan-obat-obatan' => 'Kesehatan & Obat-obatan.jpg',
        'sembako' => 'sembako.png',
        'minuman-susu' => 'minuman.png',
        'makanan-camilan' => 'snack.png',
        'pakaian-perlengkapan-rumah' => 'Pakaian & Perlengkapan Rumah.jpg',
    ];

    public function run(PublicImageUrl $images): void
    {
        $demoPhotos = ['images/demo/category-office.png', 'images/demo/category-daily.png'];

        foreach (config('product_categories', []) as $index => $category) {
            $filename = self::BUNDLED_PHOTOS[$category['slug']] ?? null;
            $photo = $filename === null ? null : 'assets/images/categories/'.$filename;
            if (! $images->exists($photo)) {
                $photo = null;
            }

            $record = Kategori::firstOrCreate(['slug' => $category['slug']], [
                'nama' => $category['name'],
                'foto' => $photo ?? $demoPhotos[$index % count($demoPhotos)],
            ]);

            if ($photo !== null && blank($record->foto)) {
                Kategori::query()->whereKey($record->id)->where('foto', $record->foto)->update(['foto' => $photo]);
            }
        }
    }
}
