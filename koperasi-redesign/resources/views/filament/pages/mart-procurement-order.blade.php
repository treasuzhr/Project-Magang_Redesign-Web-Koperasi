@use('App\Filament\Pages\MonitoringMart')
@use('App\Filament\Support\MartProcurementOrders')
@use('App\Models\PesananPengadaan')

<x-filament-panels::page>
    @php($printable = $order->status !== PesananPengadaan::CANCELLED)

    <style>
        .mart-procurement { min-width: 0; }
        .mart-procurement__meta, .mart-procurement__buttons { display: flex; align-items: center; flex-wrap: wrap; gap: .5rem 1rem; }
        .mart-procurement__meta { font-size: .875rem; }
        .mart-procurement__buttons .fi-btn { border-radius: 999px; }
        .mart-procurement__scroll { max-width: 100%; overflow-x: auto; }
        .mart-procurement .fi-modal-window-ctn { grid-template-columns: minmax(0, 1fr); }
        .mart-procurement .fi-modal-window { min-width: 0; }
        .mart-procurement__table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .mart-procurement__table th, .mart-procurement__table td { padding: .65rem .75rem; border-bottom: 1px solid #e5ece1; text-align: left; }
        .mart-procurement__table th { background: #eef3e6; font-weight: 650; }
        .mart-procurement__table .mart-procurement__number { text-align: right; }
        .mart-procurement__product { display: flex; gap: .5rem; align-items: center; min-width: 8rem; overflow-wrap: anywhere; }
        .mart-procurement__product img { flex: none; object-fit: contain; border-radius: .375rem; }
        .mart-procurement__quantity { width: 6rem; }
        .mart-procurement__error { color: #a32626; font-size: .875rem; }
        .mart-procurement__print { display: none; }

        @media print {
            body:has(.mart-procurement__print) { background: white !important; color: black !important; }
            body:has(.mart-procurement__print) :is(.fi-sidebar, .fi-sidebar-close-overlay, .fi-topbar, .fi-topbar-ctn, .fi-header, [data-filament-notifications], .mart-procurement__screen) { display: none !important; }
            body:has(.mart-procurement__print) :is(.fi-layout, .fi-main-ctn, .fi-main, .fi-page, .fi-page-main, .fi-page-content) { display: block !important; width: auto !important; max-width: none !important; margin: 0 !important; padding: 0 !important; overflow: visible !important; background: white !important; box-shadow: none !important; }
            .mart-procurement__print { display: block; color: black; background: white; }
            .mart-procurement__print h1 { font-size: 1.25rem; font-weight: 700; }
            .mart-procurement__print table { margin-top: .75rem; overflow-wrap: anywhere; }
            .mart-procurement__print th { background: white; }
            .mart-procurement__print thead { display: table-header-group; }
            .mart-procurement__print tr { break-inside: avoid; }
        }
    </style>

    <div class="mart-procurement" x-data="{}">
        <div class="mart-procurement__screen space-y-4">
            <div class="mart-procurement__buttons">
                <x-filament::button tag="a" color="gray" :href="$editable ? MonitoringMart::getUrl() : MonitoringMart::getUrl(['tab' => 'pengadaan'])">
                    {{ $editable ? 'Kembali ke daftar perlu restok' : 'Kembali' }}
                </x-filament::button>
                @if ($printable)
                    <x-filament::button color="gray" x-on:click="window.print()">Cetak daftar</x-filament::button>
                @endif
                @if ($editable)
                    <x-filament::button color="gray" x-on:click="$dispatch('open-modal', { id: 'procurement-cancel' })">Batalkan draf</x-filament::button>
                    <x-filament::button wire:click="openRelease" wire:loading.attr="disabled" wire:target="openRelease">Rilis ke stok</x-filament::button>
                @endif
            </div>

            <div class="mart-procurement__meta">
                <x-filament::badge :color="$order->statusColor()">{{ PesananPengadaan::STATUS_LABELS[$order->status] }}</x-filament::badge>
                <span>Dibuat oleh {{ $order->pembuat->name }} pada {{ MartProcurementOrders::formatDate($order->created_at) }}</span>
                @if ($order->dirilis_pada)
                    <span>Dirilis oleh {{ $order->perilis->name }} pada {{ MartProcurementOrders::formatDate($order->dirilis_pada) }}</span>
                @endif
                @if ($order->dibatalkan_pada)
                    <span>Dibatalkan pada {{ MartProcurementOrders::formatDate($order->dibatalkan_pada) }}</span>
                @endif
            </div>

            @error('order') <p class="mart-procurement__error" role="alert">{{ $message }}</p> @enderror

            <x-filament::section heading="Isi order">
                <form wire:submit="saveDraft" class="space-y-4">
                    <div class="mart-procurement__scroll">
                        <table class="mart-procurement__table">
                            <thead>
                                <tr>
                                    <th scope="col">Produk</th>
                                    <th scope="col" class="mart-procurement__number">Stok sekarang</th>
                                    <th scope="col" class="mart-procurement__number">Dipesan</th>
                                    @if ($editable)
                                        <th scope="col">Aksi</th>
                                    @elseif ($order->status === PesananPengadaan::RELEASED)
                                        <th scope="col" class="mart-procurement__number">Diterima</th>
                                        <th scope="col" class="mart-procurement__number">Stok sebelum</th>
                                        <th scope="col" class="mart-procurement__number">Stok sesudah</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @if ($editable)
                                    @forelse ($productIds as $id)
                                        @php($product = $products->get($id))
                                        <tr wire:key="draft-product-{{ $id }}">
                                            <td>@include('filament.pages.mart-procurement-product', ['product' => $product, 'name' => $product?->nama ?? 'Produk tidak tersedia'])</td>
                                            <td class="mart-procurement__number">{{ $product?->stok ?? '–' }}</td>
                                            <td class="mart-procurement__number">
                                                @if ($product)
                                                    <div class="mart-procurement__quantity ms-auto">
                                                        <x-filament::input.wrapper :valid="! $errors->has('quantities.'.$id)">
                                                            <x-filament::input type="number" min="1" step="1" required wire:model="quantities.{{ $id }}" aria-label="Jumlah dipesan {{ $product->nama }}"
                                                                x-on:input="$el.setCustomValidity('')" x-on:invalid="$el.setCustomValidity('Isi jumlah dengan angka bulat, minimal 1.')" />
                                                        </x-filament::input.wrapper>
                                                    </div>
                                                    @error('quantities.'.$id) <p class="mart-procurement__error">{{ $message }}</p> @enderror
                                                @else
                                                    {{ $quantities[$id] ?? '–' }}
                                                @endif
                                            </td>
                                            <td><x-filament::button color="gray" size="sm" wire:click="removeProduct({{ $id }})">Hapus</x-filament::button></td>
                                        </tr>
                                    @empty
                                        @if ($missingItems->isEmpty()) <tr><td colspan="4">Belum ada produk di draf.</td></tr> @endif
                                    @endforelse
                                    @foreach ($missingItems as $item)
                                        <tr wire:key="missing-product-{{ $item->id }}">
                                            <td>{{ $item->nama_produk }} (sudah dihapus)</td><td class="mart-procurement__number">–</td>
                                            <td class="mart-procurement__number">{{ $item->jumlah_dipesan }}</td>
                                            <td><x-filament::button color="gray" size="sm" wire:click="removeMissingItem({{ $item->id }})">Hapus</x-filament::button></td>
                                        </tr>
                                    @endforeach
                                @else
                                    @forelse ($order->items as $item)
                                        <tr>
                                            <td>@include('filament.pages.mart-procurement-product', ['product' => $item->produk, 'name' => $item->nama_produk])</td>
                                            <td class="mart-procurement__number">{{ $item->produk?->stok ?? '–' }}</td>
                                            <td class="mart-procurement__number">{{ $item->jumlah_dipesan }}</td>
                                            @if ($order->status === PesananPengadaan::RELEASED)
                                                <td class="mart-procurement__number">{{ $item->jumlah_diterima }}</td>
                                                <td class="mart-procurement__number">{{ $item->stok_sebelum }}</td>
                                                <td class="mart-procurement__number">{{ $item->stok_sesudah }}</td>
                                            @endif
                                        </tr>
                                    @empty
                                        <tr><td colspan="3">Tidak ada produk di order ini.</td></tr>
                                    @endforelse
                                @endif
                            </tbody>
                        </table>
                    </div>
                    @if ($editable)
                        <div class="mart-procurement__buttons">
                            <x-filament::button color="gray" x-on:click="$dispatch('open-modal', { id: 'procurement-add' })">Tambah produk</x-filament::button>
                            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="saveDraft">Simpan perubahan</x-filament::button>
                        </div>
                    @endif
                </form>
            </x-filament::section>

            @if ($editable)
                @include('filament.pages.mart-procurement-modals')
            @endif
        </div>

        @if ($printable)
            <article class="mart-procurement__print">
                <h1>Order restok {{ $order->nomor }}</h1>
                <p>{{ MartProcurementOrders::formatDate($order->created_at) }} · Dibuat oleh {{ $order->pembuat->name }}</p>
                <table class="mart-procurement__table">
                    <thead><tr><th scope="col">Produk</th><th scope="col" class="mart-procurement__number">Jumlah dipesan</th></tr></thead>
                    <tbody>
                        @forelse ($order->items as $item)
                            <tr><td>{{ $item->nama_produk }}</td><td class="mart-procurement__number">{{ $item->jumlah_dipesan }}</td></tr>
                        @empty
                            <tr><td colspan="2">Tidak ada produk di order ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </article>
        @endif
    </div>
</x-filament-panels::page>
