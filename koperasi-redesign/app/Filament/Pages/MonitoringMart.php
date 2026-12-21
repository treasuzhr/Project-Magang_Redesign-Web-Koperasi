<?php

namespace App\Filament\Pages;

use App\Models\Pesanan;
use App\Models\Produk;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\WithPagination;

class MonitoringMart extends Page
{
    use WithPagination;

    protected static ?string $title = 'Rekap Mart';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected string $view = 'filament.pages.monitoring-mart';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->role === 'admin' || $user?->isMarketAdmin() || $user?->isStoreUnitHead();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);

        $today = now(config('filament.admin_timezone'))->startOfDay();
        $start = $today->copy()->utc();
        $end = $today->copy()->addDay()->utc();
        $orders = Pesanan::query()->where('tanggal', '>=', $start)->where('tanggal', '<', $end);
        $sales = Pesanan::query()->where('status', 'selesai')
            ->where('selesai_pada', '>=', $start)->where('selesai_pada', '<', $end);

        return [
            'dateLabel' => $today->locale('id')->translatedFormat('j F Y'),
            'ordersToday' => $orders->count(),
            'salesToday' => $sales->count(),
            'totalToday' => $sales->sum('total'),
            'products' => Produk::query()->where('aktif', true)->orderBy('nama')->paginate(15),
        ];
    }
}
