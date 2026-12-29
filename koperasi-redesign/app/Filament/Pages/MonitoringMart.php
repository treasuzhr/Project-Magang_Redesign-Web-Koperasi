<?php

namespace App\Filament\Pages;

use App\Models\Pesanan;
use App\Models\Produk;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class MonitoringMart extends Page
{
    use WithPagination;

    protected static ?string $title = 'Rekap Mart';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected string $view = 'filament.pages.monitoring-mart';

    #[Url(as: 'tanggal', except: '')]
    public string $reportDate = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->role === 'admin' || $user?->isMarketAdmin() || $user?->isStoreUnitHead();
    }

    public static function getNavigationBadge(): ?string
    {
        if (! auth()->user()?->isMarketAdmin()) {
            return null;
        }

        $count = Produk::query()->where('aktif', true)->outOfStock()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);

        $timezone = config('filament.admin_timezone');
        $today = CarbonImmutable::today($timezone);
        $validation = Validator::make(
            ['tanggal' => $this->reportDate],
            ['tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString()]],
            ['tanggal.date_format' => 'Pilih tanggal yang valid.', 'tanggal.before_or_equal' => 'Pilih hari ini atau tanggal sebelumnya.'],
        );
        $dateError = $validation->errors()->first('tanggal');
        $day = $this->reportDate !== '' && $dateError === ''
            ? CarbonImmutable::createFromFormat('!Y-m-d', $this->reportDate, $timezone)
            : $today;
        $start = $day->utc();
        $end = $day->addDay()->utc();
        $orders = Pesanan::query()->where('tanggal', '>=', $start)->where('tanggal', '<', $end);
        $sales = Pesanan::query()->where('status', 'selesai')
            ->where('selesai_pada', '>=', $start)->where('selesai_pada', '<', $end);

        return [
            'today' => $today->toDateString(),
            'dateLabel' => $day->locale('id')->translatedFormat('j F Y'),
            'dateError' => $dateError,
            'ordersReceived' => $orders->count(),
            'ordersCompleted' => $sales->count(),
            'completedOrderValue' => $sales->sum('total'),
            'products' => Produk::query()->where('aktif', true)->orderBy('nama')->paginate(15),
        ];
    }
}
