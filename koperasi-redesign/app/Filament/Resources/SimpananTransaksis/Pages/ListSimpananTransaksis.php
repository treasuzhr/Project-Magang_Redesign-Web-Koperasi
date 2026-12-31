<?php

namespace App\Filament\Resources\SimpananTransaksis\Pages;

use App\AdminSavings;
use App\Filament\Resources\SimpananTransaksis\SimpananTransaksiResource;
use App\Filament\Support\ExportActions;
use App\Models\SimpananTransaksi;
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

class ListSimpananTransaksis extends ListRecords
{
    protected static string $resource = SimpananTransaksiResource::class;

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
        $counts = SimpananTransaksi::query()->selectRaw('tipe, COUNT(*) AS total')->groupBy('tipe')->pluck('total', 'tipe');

        return ['semua' => Tab::make('Semua')->icon(Heroicon::OutlinedQueueList)->badge($counts->sum()), 'setor' => Tab::make('Setor')->icon(Heroicon::OutlinedArrowDownTray)->badge($counts['setor'] ?? 0)->modifyQueryUsing(fn (Builder $query): Builder => $query->where('tipe', 'setor')), 'tarik' => Tab::make('Tarik')->icon(Heroicon::OutlinedArrowUpTray)->badge($counts['tarik'] ?? 0)->modifyQueryUsing(fn (Builder $query): Builder => $query->where('tipe', 'tarik'))];
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('record')->label('Catat transaksi')->schema(SimpananTransaksiResource::transactionFields())
            ->authorize(fn (): bool => auth()->user()?->isSavingsUnitHead() ?? false)
            ->action(fn (array $data): SimpananTransaksi => SimpananTransaksiResource::validateAction($this, fn (): SimpananTransaksi => app(AdminSavings::class)->record($data)))->successNotificationTitle('Transaksi dicatat'),
            Action::make('importSavings')->label('Impor simpanan')->color('gray')->url(SimpananTransaksiResource::getUrl('import'))
                ->visible(fn (): bool => ImportSimpanan::canAccess()),
            ExportActions::make('admin.export.simpanan', fn (self $livewire): array => [
                'tahun' => $livewire->getTableFilterState('tahun')['value'] ?? null,
                'jenis' => $livewire->getTableFilterState('jenis')['value'] ?? null,
                'anggota_id' => $livewire->getTableFilterState('anggota')['anggota_id'] ?? null,
                'tipe' => $livewire->getTableFilterState('tipe')['value'] ?? (in_array($livewire->activeTab, ['setor', 'tarik'], true) ? $livewire->activeTab : null),
            ])->visible(fn (): bool => auth()->user()?->role === 'admin')];
    }
}
