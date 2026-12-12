<?php

namespace App\Filament\Resources\SimpananTransaksis\Pages;

use App\AdminSavings;
use App\Filament\Resources\SimpananTransaksis\SimpananTransaksiResource;
use App\Models\SimpananTransaksi;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;

class ListSimpananTransaksis extends ListRecords
{
    protected static string $resource = SimpananTransaksiResource::class;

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
        $counts = SimpananTransaksi::query()->selectRaw('tipe, COUNT(*) AS total')->groupBy('tipe')->pluck('total', 'tipe');

        return ['semua' => Tab::make('Semua')->icon(Heroicon::OutlinedQueueList)->badge($counts->sum()), 'setor' => Tab::make('Setor')->icon(Heroicon::OutlinedArrowDownTray)->badge($counts['setor'] ?? 0)->modifyQueryUsing(fn (Builder $query): Builder => $query->where('tipe', 'setor')), 'tarik' => Tab::make('Tarik')->icon(Heroicon::OutlinedArrowUpTray)->badge($counts['tarik'] ?? 0)->modifyQueryUsing(fn (Builder $query): Builder => $query->where('tipe', 'tarik'))];
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('record')->label('Catat transaksi')->schema(SimpananTransaksiResource::transactionFields())
            ->action(fn (array $data): SimpananTransaksi => SimpananTransaksiResource::validateAction($this, fn (): SimpananTransaksi => app(AdminSavings::class)->record($data)))->successNotificationTitle('Transaksi dicatat'),
            Action::make('importSavings')->label('Impor setoran')->color('gray')->url(SimpananTransaksiResource::getUrl('import')),
            Action::make('template')->label('Unduh templat CSV')->color('gray')->url(fn (): string => route('admin.simpanan.template')),
            Action::make('export')->label('Ekspor')->color('gray')->url(fn (self $livewire): string => route('admin.export.simpanan', array_filter([
                'tahun' => $livewire->getTableFilterState('tahun')['value'] ?? null,
                'jenis' => $livewire->getTableFilterState('jenis')['value'] ?? null,
                'anggota_id' => $livewire->getTableFilterState('anggota')['anggota_id'] ?? null,
                'tipe' => $livewire->getTableFilterState('tipe')['value'] ?? (in_array($livewire->activeTab, ['setor', 'tarik'], true) ? $livewire->activeTab : null),
            ])))];
    }
}
