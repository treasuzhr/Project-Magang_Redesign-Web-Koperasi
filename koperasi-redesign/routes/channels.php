<?php

use App\Events\AdminQueueCreated;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel(AdminQueueCreated::CHANNEL, fn (User $user): bool => $user->role === 'admin' && ! $user->must_change_password);
