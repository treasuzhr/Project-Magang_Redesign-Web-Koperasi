<?php

namespace App\Filament\Pages;

use App\Filament\Support\MartProcurement;
use App\Models\PesananPengadaan;
use App\Models\Produk;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class MartProcurementOrder extends Page
{
    protected static ?string $slug = 'monitoring-mart/pengadaan';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.mart-procurement-order';

    #[Locked]
    public int $orderId;

    #[Locked]
    public string $orderNumber;

    #[Locked]
    public array $productIds = [];

    #[Locked]
    public array $missingItemIds = [];

    #[Locked]
    public array $releaseSnapshot = [];

    public array $quantities = [];

    public array $received = [];

    public string $productSearch = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->isMarketAdmin() === true;
    }

    public static function getRoutePath(Panel $panel): string
    {
        return parent::getRoutePath($panel).'/{record}';
    }

    public function boot(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function mount(int $record): void
    {
        $this->orderId = $record;
        $order = $this->loadOrder();
        $this->orderNumber = $order->nomor;
        $this->productIds = $order->items->pluck('produk_id')->filter()->values()->all();
        $this->missingItemIds = $order->items->whereNull('produk_id')->modelKeys();
        $this->quantities = $order->items->whereNotNull('produk_id')->pluck('jumlah_dipesan', 'produk_id')->all();
    }

    public function getTitle(): string
    {
        return $this->orderNumber;
    }

    public function getBreadcrumbs(): array
    {
        return [
            MonitoringMart::getUrl() => 'Rekap Mart',
            MonitoringMart::getUrl(['tab' => 'pengadaan']) => 'Order restok',
            $this->getTitle(),
        ];
    }

    public function addProduct(int $id): void
    {
        $this->editableOrder();
        $product = $this->selectableProducts()->find($id);
        if ($product === null) {
            throw ValidationException::withMessages(['order' => 'Produk ini sudah di draf lain atau tidak tersedia.']);
        }

        if (! in_array($id, $this->productIds, true)) {
            $this->productIds[] = $id;
            $this->quantities[$id] = $product->suggestedRestockQuantity() ?? 1;
        }
        $this->productSearch = '';
        $this->resetValidation();
        $this->dispatch('close-modal', id: 'procurement-add');
    }

    public function removeProduct(int $id): void
    {
        $this->editableOrder();
        $this->productIds = array_values(array_diff($this->productIds, [$id]));
        unset($this->quantities[$id]);
        $this->resetValidation();
    }

    public function removeMissingItem(int $id): void
    {
        $this->editableOrder();
        $this->missingItemIds = array_values(array_diff($this->missingItemIds, [$id]));
        $this->resetValidation();
    }

    public function saveDraft(MartProcurement $procurement): void
    {
        $order = $this->editableOrder();
        if ($this->missingItemIds !== []) {
            throw ValidationException::withMessages(['order' => 'Hapus baris produk yang sudah tidak ada sebelum menyimpan draf.']);
        }
        $procurement->update(auth()->user(), $order->id, $this->orderedQuantities());
        Notification::make()->success()->title('Perubahan draf disimpan.')->send();

        $this->redirect(static::getUrl(['record' => $order->id]));
    }

    public function openRelease(): void
    {
        $order = $this->editableOrder();
        $saved = $order->items->pluck('jumlah_dipesan', 'produk_id')->all();
        $entered = $this->orderedQuantities();
        if ($order->items->isEmpty()) {
            throw ValidationException::withMessages(['order' => 'Tambahkan minimal satu produk sebelum merilis order.']);
        }
        if ($this->missingItemIds !== [] || $order->items->contains('produk_id', null) || $saved != $entered) {
            throw ValidationException::withMessages(['order' => 'Periksa produk dan simpan perubahan draf sebelum merilis.']);
        }

        $this->resetValidation();
        $this->received = $this->releaseSnapshot = $order->items->pluck('jumlah_dipesan', 'id')->all();
        $this->dispatch('open-modal', id: 'procurement-release');
    }

    public function releaseOrder(MartProcurement $procurement): void
    {
        $procurement->release(auth()->user(), $this->orderId, $this->received, $this->releaseSnapshot);
        Notification::make()->success()->title("Order {$this->orderNumber} dirilis. Stok sudah diperbarui.")->send();
        $this->redirect(static::getUrl(['record' => $this->orderId]));
    }

    public function cancelOrder(MartProcurement $procurement): void
    {
        $procurement->cancel(auth()->user(), $this->orderId);
        Notification::make()->success()->title("Draf {$this->orderNumber} dibatalkan. Stok tidak berubah.")->send();
        $this->redirect(static::getUrl(['record' => $this->orderId]));
    }

    protected function getViewData(): array
    {
        $order = $this->loadOrder();
        $editable = $order->isDraft();
        $search = trim($this->productSearch);

        return [
            'order' => $order,
            'editable' => $editable,
            'products' => $editable ? Produk::query()->whereKey($this->productIds)->orderBy('nama')->get()->keyBy('id') : collect(),
            'missingItems' => $order->items->whereIn('id', $this->missingItemIds),
            'options' => $editable && $search !== '' ? $this->selectableProducts()
                ->where('nama', 'like', '%'.$search.'%')->whereNotIn('id', $this->productIds)
                ->orderBy('nama')->limit(10)->get() : collect(),
        ];
    }

    private function selectableProducts(): Builder
    {
        return Produk::query()->where('aktif', true)->whereDoesntHave('openProcurementItem',
            fn (Builder $query): Builder => $query->where('pesanan_pengadaan_id', '!=', $this->orderId));
    }

    private function loadOrder(): PesananPengadaan
    {
        return PesananPengadaan::query()
            ->with(['items' => fn ($query) => $query->orderBy('id'), 'items.produk', 'pembuat', 'perilis'])
            ->findOrFail($this->orderId);
    }

    private function editableOrder(): PesananPengadaan
    {
        $order = $this->loadOrder();
        if (! $order->isDraft()) {
            throw ValidationException::withMessages(['order' => MartProcurement::PROCESSED]);
        }

        return $order;
    }

    private function orderedQuantities(): array
    {
        $selected = array_fill_keys($this->productIds, null);

        return array_replace($selected, array_intersect_key($this->quantities, $selected));
    }
}
