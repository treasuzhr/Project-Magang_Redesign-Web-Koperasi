<?php

namespace App\Filament\Resources\SimpananTransaksis\Pages;

use App\Filament\Resources\SimpananTransaksis\SimpananTransaksiResource;
use App\ImportFile;
use App\SavingsCsvImporter;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ImportSimpanan extends Page
{
    protected static string $resource = SimpananTransaksiResource::class;

    protected string $view = 'filament.simpanan.import';

    public ?array $data = [];

    public ?string $previewToken = null;

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->isSavingsUnitHead() ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            FileUpload::make('csv')->label('File Excel (.xlsx) atau CSV')->required()
                ->acceptedFileTypes(ImportFile::MIME_TYPES)->rule('extensions:csv,xlsx')
                ->maxSize(2048)->disk('local')->directory('admin-imports')->visibility('private')
                ->preventFilePathTampering(),
        ])->statePath('data');
    }

    public function preview(): void
    {
        abort_unless(static::canAccess(), 403);
        $state = $this->form->getState();
        $path = $state['csv'] ?? null;

        if (! is_string($path) || ! str_starts_with($path, 'admin-imports/') || str_contains($path, '..')) {
            throw ValidationException::withMessages(['data.csv' => 'File impor simpanan tidak valid.']);
        }

        try {
            $preview = app(SavingsCsvImporter::class)->preview(Storage::disk('local')->path($path));
            $this->previewToken = app(SavingsCsvImporter::class)->storePreview($preview);
            $this->form->fill(['csv' => null]);
            $this->resetValidation();
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['data.csv' => collect($exception->errors())->flatten()->all()]);
        } finally {
            Storage::disk('local')->delete($path);
        }
    }

    public function confirmImport(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->previewToken === null) {
            Notification::make()->title('Pratinjau impor tidak tersedia')->body('Unggah file kembali untuk memulai impor.')->danger()->send();

            return;
        }

        try {
            $result = app(SavingsCsvImporter::class)->confirm($this->previewToken);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->join(' ');
            app(SavingsCsvImporter::class)->cancel($this->previewToken);
            $this->previewToken = null;
            Notification::make()->title('Impor belum dapat dikonfirmasi')->body($message)->danger()->send();

            return;
        }

        $this->previewToken = null;
        Notification::make()
            ->title('Impor transaksi simpanan berhasil')
            ->body('Baris valid disimpan: '.$result['created'].'. Baris salah dilewati: '.$result['skipped'].'.')
            ->success()->persistent()->send();
    }

    public function cancelImport(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->previewToken !== null) {
            app(SavingsCsvImporter::class)->cancel($this->previewToken);
        }
        $this->previewToken = null;
        Notification::make()->title('Pratinjau impor dibatalkan')->success()->send();
    }

    protected function getViewData(): array
    {
        return [
            'preview' => $this->previewToken === null ? null : app(SavingsCsvImporter::class)->pendingPreview($this->previewToken),
        ];
    }
}
