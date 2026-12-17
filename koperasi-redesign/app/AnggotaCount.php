<?php

namespace App;

use App\Models\Anggota;

class AnggotaCount
{
    public static function active(): int
    {
        return Anggota::query()->where('status', 'aktif')->count();
    }
}
