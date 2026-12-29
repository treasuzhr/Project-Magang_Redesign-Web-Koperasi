<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\AdminActions;
use App\Filament\Widgets\AdminStats;
use App\Filament\Widgets\LoanStatusChart;
use App\Filament\Widgets\OrdersChart;
use App\Filament\Widgets\SavingsChart;
use App\Filament\Widgets\SavingsTypeChart;
use App\Http\Middleware\RedirectStaffFromAdminDashboard;

class Dashboard extends \Filament\Pages\Dashboard
{
    protected static string|array $routeMiddleware = RedirectStaffFromAdminDashboard::class;

    protected static ?string $title = 'Dashboard Admin';

    protected static ?string $navigationLabel = 'Dashboard';

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'lg' => 2];
    }

    public function getWidgets(): array
    {
        return [AdminStats::class, AdminActions::class, SavingsChart::class, OrdersChart::class, LoanStatusChart::class, SavingsTypeChart::class];
    }
}
