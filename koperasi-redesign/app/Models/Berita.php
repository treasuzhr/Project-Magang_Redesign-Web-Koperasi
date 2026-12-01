<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['judul', 'slug', 'ringkasan', 'isi', 'foto', 'penulis', 'published_at'])]
class Berita extends Model
{
    use Concerns\DeletesUploadedPhoto;

    protected $table = 'beritas';

    protected function uploadedPhotoDirectory(): string
    {
        return 'news';
    }

    protected function casts(): array
    {
        return [
            'isi' => 'array',
            'published_at' => 'datetime',
        ];
    }
}
