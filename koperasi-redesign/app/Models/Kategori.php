<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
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

    public function produks(): HasMany
    {
        return $this->hasMany(Produk::class, 'kategori_id');
    }
}
