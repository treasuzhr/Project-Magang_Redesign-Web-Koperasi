<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class AdminQueueCreated implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    public const CHANNEL = 'admin.antrean';

    public function __construct(
        public readonly string $type,
        public readonly int $id,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel(self::CHANNEL);
    }

    public function broadcastAs(): string
    {
        return 'queue.created';
    }

    public function broadcastWith(): array
    {
        return [
            'type' => $this->type,
            'id' => $this->id,
            'label' => match ($this->type) {
                'orders' => 'Pesanan baru',
                'withdrawals' => 'Pengajuan tarik baru',
                'loans' => 'Pengajuan pinjaman baru',
            },
        ];
    }
}
