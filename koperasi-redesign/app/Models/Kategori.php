<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nama', 'slug', 'foto'])]
class Kategori extends Model
{
    use Concerns\DeletesUploadedPhoto;

    protected $table = 'kategoris';

    protected function uploadedPhotoDirectory(): string
    {
        return 'kategori';
    }

    protected function foto(): Attribute
    {
        return Attribute::get(function (?string $path): ?string {
            if ($path === null || ! str_starts_with($path, 'assets/images/categories/')) {
                return $path;
            }

            $bundled = config('bundled_images.categories')[$this->slug] ?? null;

            return $bundled === null ? $path : 'assets/images/shared/'.$bundled;
        });
    }

    public function produks(): HasMany
    {
        return $this->hasMany(Produk::class, 'kategori_id');
    }
}
