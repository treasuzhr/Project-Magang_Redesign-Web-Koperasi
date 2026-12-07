<?php

namespace App\Filament\Resources\Pesanans\Pages;

use App\Filament\Resources\Pesanans\PesananResource;
use App\Models\Pesanan;
use Filament\Resources\Pages\ListRecords;
use Filament\Actions\Action;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;

class ListPesanans extends ListRecords
{
    protected static string $resource = PesananResource::class;

    #[\Filament\Support\Components\Attributes\Unexposed]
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

        return ['baru' => Tab::make('Baru')->badge($counts['baru'] ?? 0)->badgeColor('warning')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'baru')->orderBy('tanggal')->orderBy('id')),
            'diproses' => Tab::make('Diproses')->badge($counts['diproses'] ?? 0)->badgeColor('gray')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'diproses')),
            'siap' => Tab::make('Siap diambil')->badge($counts['siap'] ?? 0)->badgeColor('gray')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'siap')),
            'selesai' => Tab::make('Selesai')->badge($counts['selesai'] ?? 0)->badgeColor('gray')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'selesai')),
            'batal' => Tab::make('Batal')->badge($counts['batal'] ?? 0)->badgeColor('gray')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'batal')),
            'semua' => Tab::make('Semua')->badge(array_sum($counts)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Ekspor')->url(fn (self $livewire): string => route('admin.export.pesanan', array_filter([
                'status' => $livewire->getTableFilterState('status')['value'] ?? (in_array($livewire->activeTab, ['baru', 'diproses', 'siap', 'selesai', 'batal'], true) ? $livewire->activeTab : null),
            ]))),
        ];
    }
}
