<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PesananPengadaan extends Model
{
    public const DRAFT = 'draf';

    public const RELEASED = 'dirilis';

    public const CANCELLED = 'dibatalkan';

    public const STATUS_LABELS = [self::DRAFT => 'Draf', self::RELEASED => 'Dirilis', self::CANCELLED => 'Dibatalkan'];

    protected $table = 'pesanan_pengadaan';

    protected $attributes = ['status' => self::DRAFT];

    public function items(): HasMany
    {
        return $this->hasMany(ItemPesananPengadaan::class, 'pesanan_pengadaan_id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function perilis(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dirilis_oleh');
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            self::RELEASED => 'success',
            self::CANCELLED => 'gray',
            default => 'warning',
        };
    }

    public function delete(): bool
    {
        return DB::transaction(function (): bool {
            $locked = self::query()->lockForUpdate()->find($this->getKey());
            if (! $locked?->isDraft()) {
                return false;
            }

            $locked->items()->delete();

            if (! parent::delete()) {
                throw new RuntimeException('Draf pengadaan gagal dihapus.');
            }

            return true;
        });
    }

    protected function casts(): array
    {
        return ['dirilis_pada' => 'datetime', 'dibatalkan_pada' => 'datetime'];
    }
}
