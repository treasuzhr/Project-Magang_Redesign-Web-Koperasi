<?php

namespace App\Filament\Widgets;

use App\AdminOverview;
use Filament\Support\RawJs;

class LoanStatusChart extends AdminChart
{
    protected static ?int $sort = 4;

    protected ?string $heading = 'Pinjaman menurut status';

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $series = app(AdminOverview::class)->loanStatuses();

        return ['labels' => $series['labels'], 'datasets' => [['label' => 'Pinjaman', 'data' => $series['counts'], 'backgroundColor' => ['#0E3B2B', '#315A25', '#4C7A10', '#86B239', '#A5B49E', '#CE8A2A'], 'borderWidth' => 2, 'borderColor' => '#FFFFFF']]];
    }

    protected function getOptions(): RawJs
    {
        $animationDuration = $this->getAnimationOptions()['duration'];
        $legend = $this->legendOptions();

        return RawJs::make("{locale: 'id-ID', animation: {duration: {$animationDuration}}, maintainAspectRatio: false, cutout: '68%', plugins: {legend: {$legend}, tooltip: {callbacks: {title: () => '', label: (context) => context.label + ': ' + new Intl.NumberFormat('id-ID').format(context.parsed) + ' pinjaman'}}}}");
    }
}
