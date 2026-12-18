<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['kategori_id', 'nama', 'harga', 'aktif', 'foto', 'deskripsi'])]
class Produk extends Model
{
    use Concerns\DeletesUploadedPhoto;

    protected $table = 'produks';

    protected function uploadedPhotoDirectory(): string
    {
        return 'produk';
    }

    protected function casts(): array
    {
        return [
            'harga' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(Kategori::class, 'kategori_id');
    }

    public function pesananItems(): HasMany
    {
        return $this->hasMany(PesananItem::class, 'produk_id');
    }

    public function completedOrderItems(): HasMany
    {
        return $this->pesananItems()->whereRelation('pesanan', 'status', 'selesai');
    }
}
