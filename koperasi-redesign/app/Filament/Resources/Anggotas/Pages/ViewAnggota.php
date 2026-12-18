<?php

namespace App\Filament\Resources\Anggotas\Pages;

use App\Filament\Concerns\HasResourceBackAction;
use App\Filament\Resources\Anggotas\AnggotaResource;
use Filament\Resources\Pages\ViewRecord;

class ViewAnggota extends ViewRecord
{
    use HasResourceBackAction;

    protected static string $resource = AnggotaResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->resourceBackAction()];
    }
}
