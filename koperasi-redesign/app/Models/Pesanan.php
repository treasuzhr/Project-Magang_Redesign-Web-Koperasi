<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['anggota_id', 'kode', 'status', 'total', 'metode_bayar', 'catatan', 'tanggal', 'selesai_pada', 'stok_dikurangi'])]
class Pesanan extends Model
{
    protected $table = 'pesanans';

    public const STATUSES = ['baru', 'diproses', 'siap', 'selesai', 'batal'];

    protected function casts(): array
    {
        return [
            'total' => 'integer',
            'stok_dikurangi' => 'boolean',
            'tanggal' => 'datetime', 'selesai_pada' => 'datetime',
        ];
    }

    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'anggota_id');
    }

    public function releaseStock(): void
    {
        if (! $this->stok_dikurangi) {
            return;
        }

        $items = $this->items()->whereNotNull('produk_id')->orderBy('produk_id')->get();
        foreach ($items as $item) {
            Produk::query()->whereKey($item->produk_id)->increment('stok', $item->qty);
        }

        $this->update(['stok_dikurangi' => false]);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PesananItem::class, 'pesanan_id');
    }
}
