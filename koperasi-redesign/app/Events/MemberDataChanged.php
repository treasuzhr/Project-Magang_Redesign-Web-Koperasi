<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class MemberDataChanged implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    public function __construct(
        private readonly int $memberId,
        public readonly string $type,
        public readonly int $id,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('anggota.'.$this->memberId);
    }

    public function broadcastAs(): string
    {
        return 'data.changed';
    }

    public function broadcastWith(): array
    {
        return ['type' => $this->type, 'id' => $this->id];
    }
}
