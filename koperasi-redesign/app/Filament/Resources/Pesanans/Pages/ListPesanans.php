<?php

namespace App\Filament\Resources\Pesanans\Pages;

use App\Filament\Concerns\RefreshesAdminQueueTable;
use App\Filament\Resources\Pesanans\PesananResource;
use App\Models\Pesanan;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;

class ListPesanans extends ListRecords
{
    use RefreshesAdminQueueTable;

    protected static string $resource = PesananResource::class;

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    public function getTabs(): array
    {
        $counts = Pesanan::query()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status')->all();

        return ['baru' => Tab::make('Baru')->icon(Heroicon::OutlinedSparkles)->badge($counts['baru'] ?? 0)->badgeColor('warning')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'baru')),
            'diproses' => Tab::make('Diproses')->icon(Heroicon::OutlinedClock)->badge($counts['diproses'] ?? 0)->badgeColor('gray')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'diproses')),
            'siap' => Tab::make('Siap diambil')->icon(Heroicon::OutlinedArchiveBox)->badge($counts['siap'] ?? 0)->badgeColor('gray')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'siap')),
            'selesai' => Tab::make('Selesai')->icon(Heroicon::OutlinedCheckCircle)->badge($counts['selesai'] ?? 0)->badgeColor('gray')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'selesai')),
            'batal' => Tab::make('Batal')->icon(Heroicon::OutlinedXCircle)->badge($counts['batal'] ?? 0)->badgeColor('gray')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'batal')),
            'semua' => Tab::make('Semua')->icon(Heroicon::OutlinedQueueList)->badge(array_sum($counts)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Ekspor')->url(function (self $livewire): string {
                $range = $livewire->getTableFilterState('tanggal') ?? [];

                return route('admin.export.pesanan', array_filter([
                    'status' => in_array($livewire->activeTab, Pesanan::STATUSES, true) ? $livewire->activeTab : null,
                    'dari' => $range['dari'] ?? null,
                    'sampai' => $range['sampai'] ?? null,
                ]));
            }),
        ];
    }
}
