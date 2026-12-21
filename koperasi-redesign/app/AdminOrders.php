<?php

namespace App;

use App\Events\MemberDataChanged;
use App\Models\Pesanan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminOrders
{
    public const TRANSITIONS = ['baru' => ['diproses', 'batal'], 'diproses' => ['siap', 'batal'], 'siap' => ['selesai', 'batal'], 'selesai' => [], 'batal' => []];

    public function transition(Pesanan $record, string $target): Pesanan
    {
        abort_unless(auth()->user()?->isMarketAdmin(), 403);
        DB::transaction(function () use ($record, $target): void {
            $order = Pesanan::query()->lockForUpdate()->findOrFail($record->id);
            if (! in_array($target, self::TRANSITIONS[$order->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => 'Perubahan status pesanan tidak diizinkan atau status sudah berubah.']);
            }
            if ($target === 'batal') {
                $order->releaseStock();
            }
            $order->update(['status' => $target] + ($target === 'selesai' ? ['selesai_pada' => now()] : []));
            event(new MemberDataChanged($order->anggota_id, 'order.'.$target, $order->id));
        }, 3);

        return $record->refresh();
    }
}
