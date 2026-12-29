<?php

namespace App\Filament\Support;

use App\Filament\Pages\MartProcurementOrder;
use App\Filament\Pages\MonitoringMart;
use App\Models\PesananPengadaan;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class MartProcurementOrders extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    public function boot(): void
    {
        abort_unless(auth()->user()?->isMarketAdmin(), 403);
    }

    public function table(Table $table): Table
    {
        return $table->query(PesananPengadaan::query()->with(['pembuat:id,name', 'perilis:id,name'])
            ->withCount('items')->withSum('items as total_dipesan', 'jumlah_dipesan'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->searchable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state): string => PesananPengadaan::STATUS_LABELS[$state])
                    ->color(fn (PesananPengadaan $record): string => $record->statusColor()),
                TextColumn::make('items_count')->label('Jumlah produk')->alignEnd()->numeric(locale: 'id'),
                TextColumn::make('total_dipesan')->label('Total unit dipesan')->default(0)->alignEnd()->numeric(locale: 'id'),
                TextColumn::make('created_at')->label('Dibuat oleh')
                    ->formatStateUsing(fn (PesananPengadaan $record): string => $record->pembuat->name)
                    ->description(fn (PesananPengadaan $record): string => self::formatDate($record->created_at)),
                TextColumn::make('dirilis_pada')->label('Dirilis oleh')->placeholder('–')
                    ->formatStateUsing(fn (PesananPengadaan $record): ?string => $record->perilis?->name)
                    ->description(fn (PesananPengadaan $record): ?string => $record->dirilis_pada ? self::formatDate($record->dirilis_pada) : null),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(PesananPengadaan::STATUS_LABELS)])
            ->deferFilters(false)
            ->recordActions([Action::make('open')->label('Buka')->url(fn (PesananPengadaan $record): string => MartProcurementOrder::getUrl(['record' => $record->id]))])
            ->emptyStateHeading('Belum ada order restok.')
            ->emptyStateDescription('Buat draf dari produk yang perlu restok.')
            ->emptyStateActions([Action::make('start')->label('Buat dari daftar perlu restok')->url(fn (): string => MonitoringMart::getUrl())])
            ->defaultPaginationPageOption(25)
            ->queryStringIdentifier('mart-procurement');
    }

    public static function formatDate(CarbonInterface $date): string
    {
        return $date->copy()->timezone(config('filament.admin_timezone'))->locale('id')->translatedFormat('j F Y, H.i');
    }

    public function render(): View
    {
        return view('filament.pages.mart-procurement-orders');
    }
}
