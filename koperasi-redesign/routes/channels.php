<?php

use App\Events\AdminQueueCreated;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel(AdminQueueCreated::CHANNEL, fn (User $user): bool => $user->role === 'admin' && ! $user->must_change_password);

Broadcast::channel('anggota.{id}', fn (User $user, string $id): bool => $user->role === 'anggota'
    && ! $user->must_change_password
    && ctype_digit($id)
    && $user->anggota()->whereKey($id)->where('status', 'aktif')->exists());
