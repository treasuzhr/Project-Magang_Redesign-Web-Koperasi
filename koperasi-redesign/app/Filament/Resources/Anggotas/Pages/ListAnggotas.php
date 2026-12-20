<?php

namespace App\Filament\Resources\Anggotas\Pages;

use App\Filament\Resources\Anggotas\AnggotaResource;
use App\Filament\Support\ExportActions;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAnggotas extends ListRecords
{
    protected static string $resource = AnggotaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah anggota'),
            Action::make('importMembers')->label('Impor anggota')->color('gray')->url(AnggotaResource::getUrl('import')),
            ExportActions::make('admin.export.anggota', fn (self $livewire): array => [
                'status' => $livewire->getTableFilterState('status')['value'] ?? null,
                'search' => $livewire->tableSearch ?: null,
            ]),
        ];
    }
}
