<?php

namespace App\Filament\Widgets;

use App\AdminOverview;
use Filament\Support\RawJs;

class SavingsTypeChart extends AdminChart
{
    protected static ?int $sort = 5;

    protected ?string $heading = 'Simpanan menurut jenis';

    protected ?string $description = 'Komposisi saldo bersih tiap jenis simpanan';

    protected ?string $emptyStateHeading = 'Belum ada data simpanan';

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $series = app(AdminOverview::class)->savingsByType();

        if (! $series['hasData']) {
            return [];
        }

        $labels = array_map(
            fn (string $label, int $index): string => $label.' · Rp '.number_format($series['balances'][$index], 0, ',', '.'),
            $series['labels'],
            array_keys($series['labels']),
        );

        return ['labels' => $labels, 'datasets' => [[
            'label' => 'Saldo',
            'data' => $series['balances'],
            'backgroundColor' => ['#0E3B2B', '#4C7A10', '#86B239'],
            'borderWidth' => 2,
            'borderColor' => '#FFFFFF',
        ]]];
    }

    protected function getOptions(): RawJs
    {
        $animationDuration = $this->getAnimationOptions()['duration'];
        $legend = $this->legendOptions();

        return RawJs::make("{locale: 'id-ID', animation: {duration: {$animationDuration}}, maintainAspectRatio: false, cutout: '68%', plugins: {legend: {$legend}, tooltip: {callbacks: {label: (context) => context.label.split(' · ')[0] + ': Rp ' + new Intl.NumberFormat('id-ID').format(context.parsed)}}}}");
    }
}
