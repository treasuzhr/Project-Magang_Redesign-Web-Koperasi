<?php

namespace App\Filament\Resources\Produks\Pages;

use App\Filament\Resources\Produks\ProdukResource;
use App\ImportFile;
use App\Models\Produk;
use App\ProductCsvImporter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ListProduks extends ListRecords
{
    protected static string $resource = ProdukResource::class;

    public ?array $importResult = null;

    #[Unexposed]
    public function getTableSortColumn(): ?string
    {
        return parent::getTableSortColumn() ?? 'nama';
    }

    #[Unexposed]
    public function getTableSortDirection(): ?string
    {
        return parent::getTableSortDirection() ?? 'asc';
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    public function getTabs(): array
    {
        $counts = Produk::query()->selectRaw('aktif, COUNT(*) AS total')->groupBy('aktif')->pluck('total', 'aktif');

        return [
            'semua' => Tab::make('Semua')->icon(Heroicon::OutlinedQueueList)->badge($counts->sum()),
            'aktif' => Tab::make('Aktif')->icon(Heroicon::OutlinedCube)->badge($counts[1] ?? 0)->modifyQueryUsing(fn (Builder $query) => $query->where('aktif', true)),
            'nonaktif' => Tab::make('Nonaktif')->icon(Heroicon::OutlinedArchiveBox)->badge($counts[0] ?? 0)->modifyQueryUsing(fn (Builder $query) => $query->where('aktif', false)),
        ];
    }

    public function getDefaultActiveTab(): string
    {
        return 'aktif';
    }

    protected function getHeaderActions(): array
    {
        if (! ProdukResource::canCreate()) {
            return [];
        }

        return [
            CreateAction::make()->label('Tambah produk'),
            Action::make('importProducts')->authorize(fn (): bool => ProdukResource::canCreate())->label('Impor produk')->color('gray')
                ->modalContent(fn () => view('filament.admin.product-import-templates'))
                ->schema([
                    FileUpload::make('csv')->label('File Excel (.xlsx) atau CSV')->required()->acceptedFileTypes(ImportFile::MIME_TYPES)->rule('extensions:csv,xlsx')->maxSize(2048)->disk('local')->directory('admin-imports')->visibility('private')->preventFilePathTampering(),
                ])->action(function (array $data): void {
                    $path = $data['csv'];
                    if (! is_string($path) || ! str_starts_with($path, 'admin-imports/') || str_contains($path, '..')) {
                        throw ValidationException::withMessages(['csv' => 'File impor produk tidak valid.']);
                    }
                    try {
                        $this->importResult = app(ProductCsvImporter::class)->import(Storage::disk('local')->path($path));
                    } catch (ValidationException $exception) {
                        $messages = [];
                        $statePath = $this->getMountedActionSchema()->getStatePath();
                        foreach ($exception->errors() as $field => $errors) {
                            $messages[$statePath.'.'.$field] = $errors;
                        }
                        throw ValidationException::withMessages($messages);
                    } finally {
                        Storage::disk('local')->delete($path);
                    }
                    $result = $this->importResult;
                    Notification::make()->title('Impor produk selesai')->body("Dibuat: {$result['created']}. Diperbarui: {$result['updated']}. Dilewati: {$result['skipped']}. Rincian tersedia pada Hasil impor terakhir.")->success()->persistent()->send();
                }),
            Action::make('importResult')->label('Hasil impor terakhir')->color('gray')->visible(fn (): bool => $this->importResult !== null)
                ->modalContent(fn () => view('filament.admin.product-import-result', ['result' => $this->importResult]))
                ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
        ];
    }
}
