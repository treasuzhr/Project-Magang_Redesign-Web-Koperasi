<?php

use App\Events\AdminQueueCreated;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel(AdminQueueCreated::CHANNEL, fn (User $user): bool => $user->role === 'admin' && ! $user->must_change_password);

Broadcast::channel('anggota.{id}', fn (User $user, string $id): bool => $user->role === 'anggota'
    && ! $user->must_change_password
    && ctype_digit($id)
    && $user->anggota()->whereKey($id)->where('status', 'aktif')->exists());

Broadcast::channel('pinjaman.juru-bayar', fn (User $user): bool => $user->role === 'juru_bayar'
    && $user->isLoanOfficer() && ! $user->must_change_password);
Broadcast::channel('pinjaman.ketua', fn (User $user): bool => $user->role === 'ketua_primkop'
    && $user->isLoanOfficer() && ! $user->must_change_password);
Broadcast::channel('pinjaman.unit.{unit}', fn (User $user, string $unit): bool => $user->role === 'kepala_unit'
    && $user->isLoanOfficer() && ! $user->must_change_password && (string) $user->unit_pinjaman_id === $unit);
