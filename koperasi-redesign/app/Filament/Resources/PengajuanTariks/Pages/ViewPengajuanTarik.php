<?php

namespace App\Filament\Resources\PengajuanTariks\Pages;

use App\Filament\Concerns\HasResourceBackAction;
use App\Filament\Resources\PengajuanTariks\PengajuanTarikResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Livewire\Attributes\On;

class ViewPengajuanTarik extends ViewRecord
{
    use HasResourceBackAction;

    protected static string $resource = PengajuanTarikResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->resourceBackAction(),
            ...array_map(
                fn (Action $action): Action => $action->after(fn () => $this->dispatch('withdrawal-updated')),
                PengajuanTarikResource::workflowActions(),
            ),
        ];
    }

    #[On('withdrawal-updated')]
    public function refreshApplication(): void
    {
        $this->getRecord()->refresh();
    }
}
