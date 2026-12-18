<?php

namespace App\Filament\Resources\PengajuanTariks\Pages;

use App\Filament\Concerns\RefreshesAdminQueueTable;
use App\Filament\Resources\PengajuanTariks\PengajuanTarikResource;
use App\Models\PengajuanTarikSimpanan;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;

class ListPengajuanTariks extends ListRecords
{
    use RefreshesAdminQueueTable;

    protected static string $resource = PengajuanTarikResource::class;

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
        $counts = PengajuanTarikSimpanan::query()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'menunggu' => Tab::make('Menunggu')->icon(Heroicon::OutlinedClock)->badge($counts['menunggu'] ?? 0)->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'menunggu')),
            'disetujui' => Tab::make('Disetujui')->icon(Heroicon::OutlinedCheckCircle)->badge($counts['disetujui'] ?? 0)->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'disetujui')),
            'ditolak' => Tab::make('Ditolak')->icon(Heroicon::OutlinedXCircle)->badge($counts['ditolak'] ?? 0)->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'ditolak')),
            'semua' => Tab::make('Semua')->icon(Heroicon::OutlinedQueueList)->badge($counts->sum()),
        ];
    }
}
