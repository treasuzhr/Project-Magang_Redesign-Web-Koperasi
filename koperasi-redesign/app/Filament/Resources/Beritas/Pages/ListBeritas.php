<?php

namespace App\Filament\Resources\Beritas\Pages;

use App\Filament\Resources\Beritas\BeritaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;

class ListBeritas extends ListRecords
{
    protected static string $resource = BeritaResource::class;

    #[\Filament\Support\Components\Attributes\Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah berita')];
    }

    public function getTabs(): array
    {
        return ['terbit' => Tab::make('Terbit')->icon(Heroicon::OutlinedNewspaper)->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('published_at')), 'draf' => Tab::make('Draf')->icon(Heroicon::OutlinedDocumentText)->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNull('published_at')), 'semua' => Tab::make('Semua')->icon(Heroicon::OutlinedQueueList)];
    }
}
