<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class AdminOrderCancelled implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    public function __construct(public readonly int $id) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel(AdminQueueCreated::CHANNEL);
    }

    public function broadcastAs(): string
    {
        return 'queue.created';
    }

    public function broadcastWith(): array
    {
        return ['type' => 'orders', 'id' => $this->id, 'label' => 'Pesanan dibatalkan'];
    }
}
