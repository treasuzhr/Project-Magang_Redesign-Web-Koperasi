<?php

namespace App\Filament\Support;

use App\Filament\Pages\MartProcurementOrder;
use App\Filament\Resources\Produks\ProdukResource;
use App\Models\PesananPengadaan;
use App\Models\Produk;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MartStockRecap extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    private const LOW_STOCK_LABEL = 'Hampir habis';

    private const TABS = [
        'restock' => ['Perlu restok', Heroicon::OutlinedQueueList],
        'out' => ['Habis', Heroicon::OutlinedArchiveBoxXMark],
        'low' => [self::LOW_STOCK_LABEL, Heroicon::OutlinedExclamationTriangle],
        'available' => ['Tersedia', Heroicon::OutlinedCube],
        'orders' => ['Order restok', Heroicon::OutlinedClipboardDocumentList],
    ];

    private const HEADERS = ['Nama produk', 'Kategori', 'Harga', 'Stok tersedia', 'Terjual', 'Status'];

    #[Locked]
    public string $stockTab = 'restock';

    public bool $includeInactive = false;

    protected ?string $printedAt = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->isMarketAdmin(), 403);
    }

    public function mount(): void
    {
        if (request()->query('tab') === 'pengadaan') {
            $this->stockTab = 'orders';
        }
    }

    public function selectStockTab(string $tab): void
    {
        abort_unless(isset(self::TABS[$tab]), 422);
        $this->stockTab = $tab;
        $this->deselectAllTableRecords();
        $this->resetPage();
    }

    public function updatedIncludeInactive(): void
    {
        $this->deselectAllTableRecords();
        $this->resetPage();
    }

    private function productScope(): Builder
    {
        return Produk::query()->when(! $this->includeInactive, fn (Builder $query): Builder => $query->where('aktif', true));
    }

    private function summary(): array
    {
        $query = $this->productScope();
        $this->applyFiltersToTableQuery($query);
        $this->applySearchToTableQuery($query);

        $total = (clone $query)->count();
        $out = (clone $query)->outOfStock()->count();
        $low = (clone $query)->lowStock()->count();
        $available = $total - $out - $low;

        return [
            'total' => $total,
            'out' => $out,
            'low' => $low,
            'available' => $available,
            'restock' => $out + $low,
            'orders' => PesananPengadaan::query()->where('status', PesananPengadaan::DRAFT)->count(),
            'percent' => $total > 0 ? round(100 * $available / $total, 1) : null,
        ];
    }

    public function table(Table $table): Table
    {
        return $table->query(fn (): Builder => (match ($this->stockTab) {
            'out' => $this->productScope()->outOfStock(),
            'low' => $this->productScope()->lowStock(),
            'available' => $this->productScope()->availableStock(),
            default => $this->productScope()->where('stok', '<=', config('toko.low_stock_threshold')),
        })->with(['kategori:id,nama', 'openProcurementItem.pesanan'])->withSum('completedOrderItems as units_sold', 'qty'))
            ->extraAttributes(['class' => 'mart-stock-table'])
            ->header(fn (): ?View => $this->showsSuggestions() ? view('filament.pages.mart-procurement-toolbar', [
                'eligibleCount' => $this->selectableProcurementQuery()->count(),
            ]) : null)
            ->defaultSort(fn (Builder $query): Builder => $query->orderByRaw('CASE WHEN stok <= 0 THEN 0 ELSE 1 END')->orderByDesc('units_sold'))
            ->columns([
                ViewColumn::make('nama')->label('Produk')->searchable()->sortable()
                    ->view('filament.pages.mart-stock-product-cell'),
                TextColumn::make('harga')->label('Harga')->formatStateUsing(fn (int $state): string => 'Rp '.number_format($state, 0, ',', '.'))->sortable(),
                TextColumn::make('stok')->label('Stok')->sortable(),
                TextColumn::make('units_sold')->label('Terjual')->default(0)->numeric(locale: 'id')->sortable(),
                TextColumn::make('stock_status')->label('Status')->state(fn (Produk $record): string => $record->stockStatus())->badge()
                    ->formatStateUsing($this->stockStatusLabel(...))
                    ->color(fn (string $state): string => match ($state) {
                        'Habis' => 'danger', 'Menipis' => 'warning', default => 'success'
                    }),
                TextColumn::make('suggested_quantity')->label('Saran beli')
                    ->state(fn (Produk $record): ?int => $record->suggestedRestockQuantity())
                    ->visible(fn (): bool => $this->showsSuggestions()),
            ])
            ->filters([SelectFilter::make('kategori_id')->label('Kategori')->relationship('kategori', 'nama')])
            ->deferFilters(false)
            ->recordActions([
                Action::make('addToProcurement')->label('Tambah ke order')
                    ->button()->outlined()->size('xs')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (Produk $record): bool => $this->showsSuggestions() && $record->openProcurementItem === null)
                    ->action(fn (Produk $record) => $this->addToProcurement($record)),
                Action::make('editStock')->label('Ubah stok')->color('gray')
                    ->button()->outlined()->size('xs')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (Produk $record): bool => ProdukResource::canEdit($record))
                    ->url(fn (Produk $record): string => ProdukResource::getUrl('edit', ['record' => $record])),
            ])
            ->recordActionsColumnLabel('Aksi')
            ->recordActionsAlignment('start')
            ->selectable(fn (): bool => $this->showsSuggestions())
            ->selectCurrentPageOnly()
            ->checkIfRecordIsSelectableUsing(fn (Produk $record): bool => $this->showsSuggestions() && $record->openProcurementItem === null)
            ->defaultPaginationPageOption(25)
            ->queryStringIdentifier('mart-stock')
            ->emptyStateHeading(fn (): string => in_array($this->stockTab, ['restock', 'out'], true) ? 'Semua barang tersedia.' : 'Belum ada produk pada pilihan ini.')
            ->emptyStateDescription(fn (): ?string => in_array($this->stockTab, ['restock', 'out'], true) ? 'Tidak ada barang yang perlu restok.' : null);
    }

    private function showsSuggestions(): bool
    {
        return in_array($this->stockTab, ['restock', 'out', 'low'], true);
    }

    public function selectableProcurementKeys(): array
    {
        abort_unless($this->showsSuggestions(), 403);

        return $this->selectableProcurementQuery()->pluck('produks.id')->map(fn (int $id): string => (string) $id)->all();
    }

    public function createProcurement(array $selected, MartProcurement $procurement): void
    {
        abort_unless($this->showsSuggestions(), 403);
        $query = $this->getFilteredTableQuery();
        if ($selected !== []) {
            $ids = collect($selected)->filter(fn (mixed $key): bool => is_int($key) || (is_string($key) && ctype_digit($key)))
                ->map(fn (int|string $key): int => (int) $key)->unique()->all();
            $query->whereKey($ids);
        }

        $result = $procurement->createFromSuggestions(auth()->user(), $query->pluck('produks.id')->all(), $this->includeInactive);
        $order = $result['order'];
        $notification = Notification::make();
        if ($result['skipped'] > 0) {
            $notification->body("{$result['skipped']} produk dilewati karena sudah ada di draf lain.");
        }
        if ($order === null) {
            $notification->warning()->title('Tidak ada produk yang bisa ditambahkan.')->send();
            $this->flushCachedTableRecords();

            return;
        }

        $notification->success()->title("Draf {$order->nomor} dibuat dari {$result['count']} produk. Stok belum berubah sampai order dirilis.")->send();
        $this->redirect(MartProcurementOrder::getUrl(['record' => $order->id]));
    }

    private function selectableProcurementQuery(): Builder
    {
        return $this->getFilteredTableQuery()->whereDoesntHave('openProcurementItem');
    }

    private function addToProcurement(Produk $product): void
    {
        abort_unless($this->showsSuggestions(), 403);
        $result = app(MartProcurement::class)->addSuggestedProduct(auth()->user(), $product->id, $this->includeInactive);
        $this->flushCachedTableRecords();
        $order = $result['order'];
        if ($order === null) {
            Notification::make()->warning()->title('Tidak ada produk yang bisa ditambahkan.')->send();

            return;
        }

        $notification = Notification::make()->actions([
            Action::make('viewProcurement')->label('Lihat order')->url(MartProcurementOrder::getUrl(['record' => $order->id])),
        ]);
        if ($result['added']) {
            $notification->success()->title("{$product->nama} ditambahkan ke {$order->nomor}.")->send();
        } else {
            $notification->info()->title("{$product->nama} sudah di {$order->nomor}.")->send();
        }
    }

    public function exportCsv(): StreamedResponse
    {
        abort_if($this->stockTab === 'orders', 404);
        $query = $this->getFilteredSortedTableQuery();
        $createdAt = now(config('filament.admin_timezone'));
        $headers = $this->reportHeaders();

        return response()->streamDownload(function () use ($query, $createdAt, $headers): void {
            $file = fopen('php://output', 'wb');
            try {
                fwrite($file, "\xEF\xBB\xBF");
                fputcsv($file, ['Dibuat pada', $createdAt->format('Y-m-d H:i:s P')], ',', '"', '');
                fputcsv($file, ['Ambang stok hampir habis', config('toko.low_stock_threshold')], ',', '"', '');
                fputcsv($file, $headers, ',', '"', '');
                foreach ($query->lazy() as $product) {
                    $values = array_map(static fn (mixed $value): mixed => is_string($value) && preg_match('/^(?:[\s\p{Cf}]*[=+@-]|[\t\r\n])/u', $value) ? "'".$value : $value,
                        $this->reportRow($product));
                    fputcsv($file, $values, ',', '"', '');
                }
            } finally {
                fclose($file);
            }
        }, 'rekap-barang-habis-'.$createdAt->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function printReport(): void
    {
        abort_if($this->stockTab === 'orders', 404);
        $this->printedAt = now(config('filament.admin_timezone'))->locale('id')->translatedFormat('d F Y, H:i:s');
        $this->dispatch('mart-stock-print');
    }

    public function render(): View
    {
        return view('filament.pages.mart-stock-recap', [
            'threshold' => config('toko.low_stock_threshold'),
            'summary' => $this->summary(),
            'tabs' => self::TABS,
            'headers' => $this->reportHeaders(),
            'showsSuggestions' => $this->showsSuggestions(),
            'printedAt' => $this->printedAt,
            'printRows' => $this->printedAt === null ? [] : $this->getFilteredSortedTableQuery()->get()->map($this->reportRow(...)),
        ]);
    }

    private function reportHeaders(): array
    {
        return $this->showsSuggestions() ? [...self::HEADERS, 'Saran beli'] : self::HEADERS;
    }

    private function stockStatusLabel(string $state): string
    {
        return $state === 'Menipis' ? self::LOW_STOCK_LABEL : $state;
    }

    private function reportRow(Produk $product): array
    {
        $row = [$product->nama, $product->kategori?->nama ?? '–', $product->harga, $product->stok, (int) ($product->units_sold ?? 0), $this->stockStatusLabel($product->stockStatus())];
        if ($this->showsSuggestions()) {
            $row[] = $product->suggestedRestockQuantity();
        }

        return $row;
    }
}
