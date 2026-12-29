@php($product = $getRecord())

<div class="mart-stock-product">
    <img src="{{ app(\App\PublicImageUrl::class)->resolve($product->foto) }}" alt="" width="36" height="36" loading="lazy">
    <div class="mart-stock-product__details">
        <span class="mart-stock-product__name">{{ $product->nama }}</span>
        @if ($product->kategori)
            <span class="mart-stock-product__category">{{ $product->kategori->nama }}</span>
        @endif
        @if ($product->suggestedRestockQuantity() !== null && ($draft = $product->openProcurementItem?->pesanan))
            <a class="mart-stock-product__draft" href="{{ \App\Filament\Pages\MartProcurementOrder::getUrl(['record' => $draft->id]) }}">
                Sudah di {{ $draft->nomor }}
            </a>
        @endif
    </div>
</div>
