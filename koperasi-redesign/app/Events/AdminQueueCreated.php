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
        public readonly ?int $loanUnit = null,
        public readonly ?string $loanRole = null,
        public readonly bool $updated = false,
        public readonly ?string $previousLoanRole = null,
    ) {}

    public function broadcastOn(): PrivateChannel|array
    {
        $admin = new PrivateChannel(self::CHANNEL);
        if ($this->type !== 'loans' || $this->loanUnit === null) {
            return $admin;
        }

        $roles = array_unique(array_filter([$this->loanRole ?? 'kepala_unit', $this->previousLoanRole]));
        $channels = array_map(fn (string $role): PrivateChannel => new PrivateChannel(match ($role) {
            'juru_bayar' => 'pinjaman.juru-bayar',
            'ketua_primkop' => 'pinjaman.ketua',
            default => 'pinjaman.unit.'.$this->loanUnit,
        }), $roles);

        return [$admin, ...$channels];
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
                'loans' => $this->updated ? 'Status pengajuan pinjaman diperbarui' : 'Pengajuan pinjaman baru',
            },
        ];
    }
}
