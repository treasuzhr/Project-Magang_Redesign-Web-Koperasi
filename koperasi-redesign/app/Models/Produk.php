<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['kategori_id', 'nama', 'harga', 'aktif', 'foto', 'deskripsi', 'stok'])]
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
            'stok' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    protected function foto(): Attribute
    {
        return Attribute::get(function (?string $path): ?string {
            if ($path !== 'images/demo/product-generic.png') {
                return $path;
            }

            $bundled = config('bundled_images.products')[$this->nama] ?? null;

            return $bundled === null ? $path : 'assets/images/shared/'.$bundled;
        });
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
