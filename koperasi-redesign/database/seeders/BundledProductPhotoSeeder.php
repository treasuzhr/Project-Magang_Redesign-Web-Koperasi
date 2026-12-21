<?php

namespace Database\Seeders;

use App\Models\Produk;
use App\PublicImageUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;

class BundledProductPhotoSeeder extends Seeder
{
    public function run(PublicImageUrl $images): void
    {
        foreach (config('bundled_images.products', []) as $name => $file) {
            $path = 'assets/images/shared/'.$file;
            if ($images->exists($path)) {
                Produk::query()->where('nama', $name)
                    ->where(fn (Builder $query): Builder => $query->whereNull('foto')->orWhere('foto', ''))
                    ->update(['foto' => $path]);
            }
        }
    }
}
