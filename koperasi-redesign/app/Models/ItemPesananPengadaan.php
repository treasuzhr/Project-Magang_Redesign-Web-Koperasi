<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemPesananPengadaan extends Model
{
    protected $table = 'item_pesanan_pengadaan';

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(PesananPengadaan::class, 'pesanan_pengadaan_id');
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }

    protected function casts(): array
    {
        return ['jumlah_dipesan' => 'integer', 'jumlah_diterima' => 'integer', 'stok_sebelum' => 'integer', 'stok_sesudah' => 'integer'];
    }
}
