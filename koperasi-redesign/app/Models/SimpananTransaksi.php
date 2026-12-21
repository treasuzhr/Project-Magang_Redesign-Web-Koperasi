<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['anggota_id', 'pengajuan_tarik_simpanan_id', 'jenis', 'tipe', 'nominal', 'tanggal', 'sumber', 'keterangan', 'koreksi_dari_id'])]
class SimpananTransaksi extends Model
{
    protected $table = 'simpanan_transaksis';

    public const SUKARELA_NABUNG = 'sukarela_nabung';

    // Empat jenis yang dipakai perhitungan ringkasan lama.
    public const JENIS = ['pokok', 'wajib', 'sukarela', 'khusus'];

    public const JENIS_LEDGER = [...self::JENIS, self::SUKARELA_NABUNG];

    public const TIPE = ['setor', 'tarik'];

    public const SUMBER = ['potong_gaji', 'manual', 'shu'];

    /** @return array<string, string> */
    public static function jenisOptions(): array
    {
        return array_combine(self::JENIS_LEDGER, array_map(self::jenisLabel(...), self::JENIS_LEDGER));
    }

    public static function jenisLabel(string $jenis): string
    {
        return $jenis === self::SUKARELA_NABUNG ? 'Nabung' : ucfirst($jenis);
    }

    /** @return array<string, string> */
    public static function recordableTypes(mixed $jenis): array
    {
        // Penarikan Nabung dicatat melalui persetujuan pengajuan tarik.
        $types = $jenis === self::SUKARELA_NABUNG ? ['setor'] : self::TIPE;

        return array_combine($types, array_map('ucfirst', $types));
    }

    #[Scope]
    protected function activeNabungDeposits(Builder $query): void
    {
        $query->activeNabungTransactions()->where('tipe', 'setor');
    }

    #[Scope]
    protected function activeNabungTransactions(Builder $query): void
    {
        $query->where('jenis', self::SUKARELA_NABUNG)->whereNull('koreksi_dari_id')->whereDoesntHave('dikoreksiOleh');
    }

    protected function casts(): array
    {
        return [
            'nominal' => 'integer',
            'tanggal' => 'date',
        ];
    }

    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'anggota_id');
    }

    public function koreksiDari(): BelongsTo
    {
        return $this->belongsTo(self::class, 'koreksi_dari_id');
    }

    public function dikoreksiOleh(): HasOne
    {
        return $this->hasOne(self::class, 'koreksi_dari_id');
    }

    public function pengajuanTarikSimpanan(): BelongsTo
    {
        return $this->belongsTo(PengajuanTarikSimpanan::class, 'pengajuan_tarik_simpanan_id');
    }
}
