<?php

namespace App\Filament\Resources\Produks\Pages;

use App\AdminCatalog;
use App\Filament\Resources\Produks\ProdukResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

class EditProduk extends EditRecord
{
    protected static string $resource = ProdukResource::class;

    protected function authorizeAccess(): void
    {
        abort_unless(ProdukResource::canEdit($this->getRecord()), 403);
        parent::authorizeAccess();
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(AdminCatalog::class)->saveProduct($data, $record);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (array_key_exists('foto', $data) && is_array($data['foto'])) {
            $files = array_values(array_filter($data['foto'], fn (mixed $file): bool => filled($file)));
            $data['foto'] = count($files) === 1 ? $files[0] : null;
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return ProdukResource::getUrl('index');
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()
            ->label('Simpan')
            ->livewireTarget('save,data.foto');
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label('Batal');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToProducts')
                ->label('Kembali')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->outlined()
                ->url($this->getRedirectUrl()),
        ];
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Produk berhasil disimpan.';
    }
}
