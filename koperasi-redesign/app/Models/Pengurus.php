<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['periode', 'nama', 'jabatan', 'kelompok', 'foto', 'urutan', 'aktif', 'atasan_id'])]
class Pengurus extends Model
{
    protected $table = 'pengurus';

    protected function casts(): array
    {
        return ['urutan' => 'integer', 'aktif' => 'boolean'];
    }

    public function atasan(): BelongsTo
    {
        return $this->belongsTo(self::class, 'atasan_id');
    }

    public function bawahan(): HasMany
    {
        return $this->hasMany(self::class, 'atasan_id');
    }
}
