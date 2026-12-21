<?php

namespace App\Filament\Resources\Produks\Pages;

use App\AdminCatalog;
use App\Filament\Resources\Produks\ProdukResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateProduk extends CreateRecord
{
    protected static string $resource = ProdukResource::class;

    protected function authorizeAccess(): void
    {
        abort_unless(ProdukResource::canCreate(), 403);
        parent::authorizeAccess();
    }

    protected function handleRecordCreation(array $data): Model
    {
        return app(AdminCatalog::class)->saveProduct($data);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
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

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->label('Simpan')
            ->livewireTarget('create,data.foto');
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label('Batal');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Produk berhasil ditambahkan.';
    }
}
