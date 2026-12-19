<?php

namespace App\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;

trait HasResourceBackAction
{
    #[Locked]
    public ?string $resourceBackUrl = null;

    public function mountHasResourceBackAction(): void
    {
        $indexUrl = $this->getResourceUrl('index');
        $previousUrl = url()->previous();

        $this->resourceBackUrl = explode('?', $previousUrl, 2)[0] === $indexUrl ? $previousUrl : $indexUrl;
    }

    protected function resourceBackAction(): Action
    {
        return Action::make('backToList')
            ->label('Kembali')
            ->icon(Heroicon::OutlinedArrowLeft)
            ->color('gray')
            ->outlined()
            ->url($this->resourceBackUrl ?? $this->getResourceUrl('index'));
    }
}
