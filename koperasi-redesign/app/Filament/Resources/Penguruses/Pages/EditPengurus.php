<?php

namespace App\Filament\Resources\Penguruses\Pages;

use App\Filament\Resources\Penguruses\PengurusResource;
use App\Models\Pengurus;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Storage;

class EditPengurus extends EditRecord
{
    protected static string $resource = PengurusResource::class;

    private ?string $previousPhoto = null;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->previousPhoto = $this->getRecord()->foto;

        return $data;
    }

    protected function afterSave(): void
    {
        $photo = $this->previousPhoto;
        if ($photo === null || $photo === '' || $photo === $this->getRecord()->foto
            || str_starts_with($photo, 'assets/') || str_starts_with($photo, 'images/demo/')) {
            return;
        }

        $stillUsed = Pengurus::query()->where('foto', $photo)->whereKeyNot($this->getRecord()->getKey())->exists();
        if (! $stillUsed) {
            Storage::disk('public')->delete($photo);
        }
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Hapus')];
    }
}
