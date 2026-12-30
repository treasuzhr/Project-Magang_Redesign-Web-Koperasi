<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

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

    #[Scope]
    protected function outOfStock(Builder $query): void
    {
        $query->where('stok', '<=', 0);
    }

    #[Scope]
    protected function lowStock(Builder $query): void
    {
        $query->where('stok', '>', 0)->where('stok', '<=', config('toko.low_stock_threshold'));
    }

    #[Scope]
    protected function availableStock(Builder $query): void
    {
        $query->where('stok', '>', config('toko.low_stock_threshold'));
    }

    public function stockStatus(): string
    {
        return match (true) {
            $this->stok <= 0 => 'Habis',
            $this->stok <= config('toko.low_stock_threshold') => 'Menipis',
            default => 'Tersedia',
        };
    }

    public function suggestedRestockQuantity(): ?int
    {
        if ($this->stok > config('toko.low_stock_threshold')) {
            return null;
        }

        return max(1, config('toko.stock_target') - $this->stok);
    }

    public function openProcurementItem(): HasOne
    {
        return $this->hasOne(ItemPesananPengadaan::class, 'produk_id')
            ->whereRelation('pesanan', 'status', PesananPengadaan::DRAFT);
    }
}
