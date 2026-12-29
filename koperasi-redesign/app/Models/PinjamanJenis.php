<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['kode', 'nama', 'bunga_persen_per_bulan', 'plafon_maks', 'tenor_maks', 'butuh_dokumen_akad'])]
class PinjamanJenis extends Model
{
    protected $table = 'pinjaman_jenis';

    public const KODE = ['toko', 'usipa', 'usipa_khusus'];

    public const USP_KHUSUS = 'usipa_khusus';

    public const UNIT_LABELS = [
        'toko' => 'Unit Toko',
        'usipa' => 'Unit Simpan Pinjam Anggota',
        self::USP_KHUSUS => 'Unit Simpan Pinjam Khusus',
    ];

    public const EXTRA_DOCUMENT_THRESHOLD = 50_000_000;

    public const DOCUMENT_PATHS = [
        'akad_document' => 'dokumen_akad_path',
        'insurance_document' => 'dokumen_asuransi_path',
        'heir_selfie' => 'foto_ahli_waris_path',
    ];

    public function requiresExtraDocuments(int $amount): bool
    {
        return $this->kode === self::USP_KHUSUS && $amount > self::EXTRA_DOCUMENT_THRESHOLD;
    }

    public function requiresAkadDocument(): bool
    {
        return $this->kode === self::USP_KHUSUS || $this->butuh_dokumen_akad;
    }

    public function unitLabel(): string
    {
        return self::UNIT_LABELS[$this->kode] ?? $this->nama;
    }

    protected function casts(): array
    {
        return [
            'bunga_persen_per_bulan' => 'decimal:4',
            'plafon_maks' => 'integer',
            'tenor_maks' => 'integer',
            'butuh_dokumen_akad' => 'boolean',
        ];
    }

    public function pinjamans(): HasMany
    {
        return $this->hasMany(Pinjaman::class, 'pinjaman_jenis_id');
    }
}
