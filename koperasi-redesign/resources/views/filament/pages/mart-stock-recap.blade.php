<section class="mart-stock-recap" x-data="{}" x-on:mart-stock-print.window="requestAnimationFrame(() => window.print())" aria-labelledby="mart-stock-heading">
    <style>
        .mart-stock-recap { min-width: 0; }
        .mart-stock-recap__header { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 1rem; margin-bottom: 1rem; }
        .mart-stock-recap__breadcrumb, .mart-stock-recap__description { color: #52635a; font-size: .875rem; }
        .mart-stock-recap__breadcrumb a:hover { text-decoration: underline; }
        .mart-stock-recap__title { margin-block: .25rem; color: #173d2b; font-size: 1.5rem; font-weight: 750; line-height: 1.2; }
        .mart-stock-recap__actions, .mart-stock-recap__filters { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .mart-stock-recap__actions .fi-btn { border-radius: 999px; }
        .mart-stock-recap__summary { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem; margin-bottom: 1rem; }
        .mart-stock-recap__metric { min-width: 0; border: 1px solid #e0e9dd; border-radius: 1rem; background: white; padding: 1rem; }
        .mart-stock-recap__metric dt { color: #52635a; font-size: .875rem; }
        .mart-stock-recap__metric dd { font-size: 1.3rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .mart-stock-recap__metric small { color: #52635a; }
        .mart-stock-recap__metric--out { background: #fff7e5; border-color: #f1dfb4; color: #795700; }
        .mart-stock-recap__meter { display: block; appearance: none; width: 100%; height: .375rem; margin-top: .5rem; border: 0; border-radius: 999px; overflow: hidden; background: #e5ecdf; accent-color: #6a9632; }
        .mart-stock-recap__meter::-webkit-progress-bar { background: #e5ecdf; }
        .mart-stock-recap__meter::-webkit-progress-value { background: #6a9632; border-radius: 999px; }
        .mart-stock-recap__meter::-moz-progress-bar { background: #6a9632; border-radius: 999px; }
        .mart-stock-recap__filters { justify-content: space-between; margin-bottom: .75rem; }
        .mart-stock-table { container-type: inline-size; min-width: 0; }
        .mart-stock-table .fi-ta-header-ctn:has(> .mart-procurement-toolbar) { display: grid; align-items: center; grid-template-columns: minmax(0, 1fr) auto; border-bottom: 1px solid #e5ece1; }
        .mart-stock-table .mart-procurement-toolbar.fi-ta-header,
        .mart-stock-table .fi-ta-header-ctn:has(> .mart-procurement-toolbar) > .fi-ta-header-toolbar { padding: .75rem 1rem; border: 0; }
        .mart-procurement-toolbar.fi-ta-header, .mart-procurement-toolbar__selection { display: flex; flex-direction: row; flex-wrap: wrap; justify-content: flex-start; align-items: center; gap: .5rem .75rem; }
        .mart-procurement-toolbar__selection { font-size: .875rem; }
        .mart-stock-recap .fi-ta-ctn:has(.mart-procurement-toolbar) .fi-ta-selection-indicator { display: none !important; }
        .mart-stock-table .fi-ta-content-ctn { overflow-x: auto; }
        .mart-stock-table .fi-ta-header-cell { padding: .75rem .5rem; }
        .mart-stock-table .fi-ta-text { padding: .65rem .5rem; }
        .mart-stock-table .fi-ta-cell:has(.fi-ta-actions) { width: 1%; padding: .5rem .75rem .5rem .5rem; }
        .mart-stock-table .fi-ta-cell .fi-ta-actions { flex-wrap: nowrap; justify-content: flex-start; gap: .375rem; width: max-content; }
        .mart-stock-table .fi-ta-cell .fi-ta-actions .fi-btn { flex: none; white-space: nowrap; }
        .mart-stock-table .fi-ta-cell-harga { white-space: nowrap; }
        .mart-stock-product { display: flex; align-items: center; gap: .625rem; min-width: 10rem; padding: .625rem .5rem; }
        .mart-stock-product img { width: 36px; height: 36px; flex: none; border-radius: .5rem; object-fit: contain; background: #f4f7f1; }
        .mart-stock-product__details { display: grid; gap: .125rem; min-width: 0; line-height: 1.3; overflow-wrap: anywhere; white-space: normal; }
        .mart-stock-product__name { font-size: .875rem; font-weight: 600; }
        .mart-stock-product__category { font-size: .75rem; color: #52635a; }
        .mart-stock-product__draft { justify-self: start; padding: .125rem .5rem; border-radius: 999px; background: #edf3e5; color: #31553a; font-size: .75rem; font-weight: 600; }
        .mart-stock-product__draft:is(:hover, :focus-visible) { text-decoration: underline; }

        @container (max-width: 42rem) {
            .mart-stock-table .fi-ta-header-ctn:has(> .mart-procurement-toolbar) { grid-template-columns: minmax(0, 1fr); }
            .mart-stock-table .fi-ta-header-ctn:has(> .mart-procurement-toolbar) > .fi-ta-header-toolbar { padding-top: 0; }
        }
        .mart-stock-recap__filters .primkop-tabs { width: auto; min-width: 0; }
        .mart-stock-recap__toggle { display: inline-flex; align-items: center; gap: .5rem; font-size: .875rem; }
        .mart-stock-recap__toggle input { appearance: none; display: inline-flex; flex: none; align-items: center; width: 2rem; height: 1.125rem; padding: .125rem; border-radius: 999px; background: #68796f; cursor: pointer; }
        .mart-stock-recap__toggle input::before { content: ''; width: .875rem; height: .875rem; border-radius: 50%; background: white; }
        .mart-stock-recap__toggle input:checked { justify-content: flex-end; background: #287041; }
        .mart-stock-recap__toggle input:focus-visible { outline: 2px solid #287041; outline-offset: 3px; }
        .mart-stock-recap__print { display: none; }

        @media (max-width: 1100px) { .mart-stock-recap__summary { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 480px) { .mart-stock-recap__summary { grid-template-columns: minmax(0, 1fr); } }

        @media print {
            body:has(.mart-stock-recap__print), body:has(.mart-stock-recap__print) .fi-main { background: white !important; color: black !important; }
            body:has(.mart-stock-recap__print) :is(.fi-sidebar, .fi-sidebar-close-overlay, .fi-topbar, .fi-topbar-ctn, .fi-header, .fi-simple-header, .fi-notifications),
            body:has(.mart-stock-recap__print) .fi-page-content > :not(.mart-stock-recap):not(:has(.mart-stock-recap)),
            .mart-stock-recap:has(.mart-stock-recap__print) .mart-stock-recap__screen { display: none !important; }
            body:has(.mart-stock-recap__print) :is(.fi-layout, .fi-main-ctn, .fi-main, .fi-page, .fi-page-main, .fi-page-content) { display: block !important; width: auto !important; max-width: none !important; margin: 0 !important; padding: 0 !important; overflow: visible !important; }
            .mart-stock-recap__print { display: block; color: black; background: white; }
            .mart-stock-recap__print h1 { font-size: 1.3rem; font-weight: 700; }
            .mart-stock-recap__print .mart-stock-recap__summary { grid-template-columns: repeat(4, minmax(0, 1fr)); margin-block: .75rem; break-inside: avoid; }
            .mart-stock-recap__print .mart-stock-recap__metric { background: white !important; color: black !important; border-color: #bbb; padding: .4rem; box-shadow: none; }
            .mart-stock-recap__print .mart-stock-recap__metric dt { color: black; }
            .mart-stock-recap__print table { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 9pt; }
            .mart-stock-recap__print thead { display: table-header-group; }
            .mart-stock-recap__print tr { break-inside: avoid; }
            .mart-stock-recap__print :is(th, td) { padding: .3rem; border-bottom: 1px solid #bbb; text-align: left; overflow-wrap: anywhere; }
            .mart-stock-recap__print :is(th, td):first-child { width: 26%; }
        }
    </style>

    <div class="mart-stock-recap__screen">
        <header class="mart-stock-recap__header">
            <div>
                <nav class="mart-stock-recap__breadcrumb" aria-label="Lokasi rekap stok">
                    <a href="{{ \App\Filament\Pages\MonitoringMart::getUrl() }}">Rekap Mart</a>
                    <span aria-hidden="true"> / </span><span aria-current="page">Barang habis</span>
                </nav>
                <h2 id="mart-stock-heading" class="mart-stock-recap__title">Rekapitulasi barang habis</h2>
                <p class="mart-stock-recap__description">Pantau barang yang habis dan perlu restok.</p>
            </div>
            @if ($stockTab !== 'orders')
                <div class="mart-stock-recap__actions">
                    <x-filament::button color="gray" wire:click="exportCsv" wire:loading.attr="disabled" wire:target="exportCsv">Ekspor CSV</x-filament::button>
                    <x-filament::button color="gray" wire:click="printReport" wire:loading.attr="disabled" wire:target="printReport">Cetak laporan</x-filament::button>
                </div>
            @endif
        </header>

        @include('filament.pages.mart-stock-summary', ['showMeter' => true])

        <div class="mart-stock-recap__filters">
            <nav class="primkop-tabs" aria-label="Status stok dan order restok">
                @foreach ($tabs as $key => [$label, $icon])
                    <button
                        type="button"
                        @class(['primkop-tab', 'is-active' => $stockTab === $key])
                        aria-pressed="{{ $stockTab === $key ? 'true' : 'false' }}"
                        wire:key="mart-stock-tab-{{ $key }}"
                        wire:click="selectStockTab('{{ $key }}')"
                    >
                        @if ($stockTab === $key)
                            <x-filament::icon :icon="$icon" />
                        @endif
                        <span>{{ $label }}</span>
                        <span class="primkop-tab-count">{{ $summary[$key] }}</span>
                    </button>
                @endforeach
            </nav>
            @if ($stockTab !== 'orders')
                <label class="mart-stock-recap__toggle">
                    <input type="checkbox" role="switch" wire:model.live="includeInactive">
                    Sertakan produk nonaktif
                </label>
            @endif
        </div>

        @if ($stockTab === 'orders')
            @livewire(\App\Filament\Support\MartProcurementOrders::class)
        @else
            {{ $this->table }}
        @endif
    </div>

    @if ($printedAt !== null)
        <article class="mart-stock-recap__print">
            <h1>Rekapitulasi barang habis</h1>
            <p>Dicetak {{ $printedAt }} oleh {{ auth()->user()->name }}</p>
            <p>Ambang stok hampir habis ≤ {{ $threshold }}. Pilihan {{ $tabs[$stockTab][0] }}.</p>
            @include('filament.pages.mart-stock-summary', ['showMeter' => false])
            <table>
                <thead><tr>@foreach ($headers as $header)<th scope="col">{{ $header }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($printRows as $row)
                        @php([$name, $category, $price, $stock, $sold, $status] = $row)
                        <tr><td>{{ $name }}</td><td>{{ $category }}</td><td>Rp {{ number_format($price, 0, ',', '.') }}</td><td>{{ $stock }}</td><td>{{ $sold }}</td><td>{{ $status }}</td>@if ($showsSuggestions)<td>{{ $row[6] }}</td>@endif</tr>
                    @empty
                        <tr><td colspan="{{ count($headers) }}">Tidak ada produk pada pilihan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </article>
    @endif
</section>
