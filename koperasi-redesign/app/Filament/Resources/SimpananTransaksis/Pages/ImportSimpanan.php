<?php

namespace App\Filament\Resources\SimpananTransaksis\Pages;

use App\Filament\Resources\SimpananTransaksis\SimpananTransaksiResource;
use App\SavingsCsvImporter;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class ImportSimpanan extends Page
{
    private const TABS = ['semua' => 'Semua', 'pokok' => 'Pokok', 'wajib' => 'Wajib', 'sukarela' => 'Sukarela', 'khusus' => 'Khusus'];

    protected static string $resource = SimpananTransaksiResource::class;

    protected string $view = 'filament.simpanan.import';

    public ?array $data = [];

    public ?string $previewToken = null;

    #[Locked]
    public string $activeType = 'semua';

    public function mount(): void
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
        $type = request()->query('jenis', 'semua');
        abort_unless(is_string($type) && isset(self::TABS[$type]), 404);
        $this->activeType = $type;
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            FileUpload::make('csv')->label('File Excel atau CSV')->required()
                ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                ->maxSize(2048)->disk('local')->directory('admin-imports')->visibility('private')
                ->preventFilePathTampering(),
        ])->statePath('data');
    }

    public function preview(): void
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
        $state = $this->form->getState();
        $path = $state['csv'] ?? null;

        if (! is_string($path) || ! str_starts_with($path, 'admin-imports/') || str_contains($path, '..')) {
            throw ValidationException::withMessages(['data.csv' => 'File impor simpanan tidak valid.']);
        }

        try {
            $selectedType = $this->activeType === 'semua' ? null : $this->activeType;
            $preview = app(SavingsCsvImporter::class)->preview(Storage::disk('local')->path($path), $selectedType);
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
        abort_unless(auth()->user()?->role === 'admin', 403);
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
        abort_unless(auth()->user()?->role === 'admin', 403);
        if ($this->previewToken !== null) {
            app(SavingsCsvImporter::class)->cancel($this->previewToken);
        }
        $this->previewToken = null;
        Notification::make()->title('Pratinjau impor dibatalkan')->success()->send();
    }

    protected function getViewData(): array
    {
        return [
            'types' => self::TABS,
            'templateType' => $this->activeType === 'semua' ? 'wajib' : $this->activeType,
            'preview' => $this->previewToken === null ? null : app(SavingsCsvImporter::class)->pendingPreview($this->previewToken),
        ];
    }
}
