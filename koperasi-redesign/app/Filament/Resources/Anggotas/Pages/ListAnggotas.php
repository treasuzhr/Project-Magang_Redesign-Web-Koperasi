<?php

namespace App\Filament\Resources\Anggotas\Pages;

use App\Filament\Resources\Anggotas\AnggotaResource;
use Filament\Actions\CreateAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListAnggotas extends ListRecords
{
    protected static string $resource = AnggotaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah anggota'),
            Action::make('export')->label('Ekspor')->url(fn (self $livewire): string => route('admin.export.anggota', array_filter([
                'status' => $livewire->getTableFilterState('status')['value'] ?? null,
                'search' => $livewire->tableSearch ?: null,
            ]))),
        ];
    }
}
