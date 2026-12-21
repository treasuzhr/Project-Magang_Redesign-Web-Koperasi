<?php

namespace App\Filament\Resources\Anggotas\Pages;

use App\Filament\Resources\Anggotas\AnggotaResource;
use App\ImportFile;
use App\MemberWorkbookImporter;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class ImportAnggotas extends Page
{
    protected static string $resource = AnggotaResource::class;

    protected static ?string $title = 'Impor anggota';

    protected string $view = 'filament.anggota.import';

    public ?array $data = [];

    #[Locked]
    public ?string $previewToken = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            FileUpload::make('file')->label('File Excel (.xlsx) atau CSV')->required()
                ->acceptedFileTypes(ImportFile::MIME_TYPES)
                ->rule('extensions:csv,xlsx')->maxSize(2048)->disk('local')->directory('admin-imports')->visibility('private')
                ->preventFilePathTampering(),
        ])->statePath('data');
    }

    public function preview(): void
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
        $path = $this->form->getState()['file'] ?? null;
        if (! is_string($path) || ! str_starts_with($path, 'admin-imports/') || str_contains($path, '..')) {
            throw ValidationException::withMessages(['data.file' => 'File impor anggota tidak valid.']);
        }

        try {
            $rows = app(MemberWorkbookImporter::class)->preview(Storage::disk('local')->path($path));
            $this->cancelImport();
            $this->previewToken = Str::random(48);
            Cache::put($this->previewKey(), $rows, now()->addMinutes(30));
            $this->resetValidation();
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['data.file' => collect($exception->errors())->flatten()->all()]);
        } finally {
            Storage::disk('local')->delete($path);
            $this->form->fill(['file' => null]);
        }
    }

    public function confirmImport(): void
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
        $key = $this->previewKey();
        if ($key === null) {
            return;
        }

        try {
            Cache::lock($key.':confirm', 60)->get(function () use ($key): void {
                $rows = Cache::pull($key);
                $this->previewToken = null;
                if ($rows === null) {
                    Notification::make()->title('Pratinjau kedaluwarsa. Unggah file kembali.')->warning()->send();

                    return;
                }
                $count = app(MemberWorkbookImporter::class)->confirm($rows);
                Notification::make()->title($count.' akun anggota dibuat')->body((count($rows) - $count).' baris dilewati.')->success()->send();
            });
        } catch (ValidationException|UniqueConstraintViolationException) {
            Notification::make()->title('Data berubah sejak pratinjau. Unggah file kembali.')->danger()->send();
        }
    }

    public function cancelImport(): void
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
        $key = $this->previewKey();
        if ($key !== null) {
            Cache::forget($key);
        }
        $this->previewToken = null;
    }

    protected function getViewData(): array
    {
        $key = $this->previewKey();
        $rows = $key === null ? null : Cache::get($key);

        return ['rows' => $rows, 'valid' => collect($rows)->whereNull('reason')->count()];
    }

    private function previewKey(): ?string
    {
        return $this->previewToken === null ? null : 'member-import:'.auth()->id().':'.$this->previewToken;
    }
}
