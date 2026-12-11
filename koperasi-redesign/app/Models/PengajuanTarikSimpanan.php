<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['anggota_id', 'nominal', 'status', 'tanggal_pengajuan', 'request_token', 'catatan_admin', 'diproses_oleh', 'diproses_pada'])]
class PengajuanTarikSimpanan extends Model
{
    public const STATUSES = ['menunggu', 'disetujui', 'ditolak'];

    protected function casts(): array
    {
        return [
            'nominal' => 'integer',
            'tanggal_pengajuan' => 'date',
            'diproses_pada' => 'datetime',
        ];
    }

    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'anggota_id');
    }

    public function diprosesOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diproses_oleh');
    }

    public function transaksiSimpanan(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(SimpananTransaksi::class, 'pengajuan_tarik_simpanan_id');
    }
}
