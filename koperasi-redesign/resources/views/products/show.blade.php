@extends('layouts.public')

@section('title', $product['display_name'].' | Katalog Produk Primkop Pullahta Hankam')
@section('description', filled($product['description']) ? $product['display_name'].' — '.$product['description'] : 'Detail produk '.$product['display_name'].' di katalog Def.MART Primkop Pullahta Hankam.')

@push('page-assets')
    @vite(['resources/css/products.css', 'resources/js/products.js'])
@endpush

@section('content')
    <main class="product-catalog product-detail-page" data-product-detail data-cart-products-url="{{ route('cart.products') }}"
        data-guest-cart-add-url="{{ route('cart.add-for-guest') }}" data-csrf-token="{{ csrf_token() }}"
        data-authenticated="{{ auth()->check() ? 'true' : 'false' }}">
        <nav class="pd-breadcrumbs" aria-label="Breadcrumb">
            <a href="{{ route('home') }}">Beranda</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('products.index') }}">Produk</a>
            @if ($product['category'] && $product['category_label'])
                <span aria-hidden="true">/</span>
                <a href="{{ route('products.index', ['kategori' => $product['category']]) }}">{{ $product['category_label'] }}</a>
            @endif
            <span aria-hidden="true">/</span>
            <span aria-current="page">{{ $product['display_name'] }}</span>
        </nav>

        <section class="pd-layout" aria-labelledby="product-detail-title">
            <div class="pd-media">
                <img src="{{ $product['image'] }}" alt="{{ $product['display_name'] }}" fetchpriority="high" width="640" height="480">
            </div>

            <div class="pd-info" data-product-card data-product-id="{{ $product['id'] }}" data-product-name="{{ $product['display_name'] }}" data-product-price="{{ $product['price'] }}" data-product-stock="{{ $product['stock'] }}">
                @if ($product['category'] && $product['category_label'])
                    <a class="pd-category-link" href="{{ route('products.index', ['kategori' => $product['category']]) }}">{{ $product['category_label'] }}</a>
                @endif

                <h1 id="product-detail-title">{{ $product['display_name'] }}</h1>
                <p class="pd-price">Rp {{ number_format($product['price'], 0, ',', '.') }}</p>
                <p class="pc-stock">{{ $product['stock'] > 0 ? 'Stok tersedia '.$product['stock'] : 'Stok habis' }}</p>

                @if (filled($product['description']))
                    <div class="pd-description">
                        <h2>Deskripsi</h2>
                        <p>{!! nl2br(e($product['description'])) !!}</p>
                    </div>
                @endif

                @if ($product['stock'] > 0)
                <div class="pd-purchase">
                    @guest
                        <form method="POST" action="{{ route('cart.add-for-guest') }}" class="pd-guest-form" data-guest-add-form>
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $product['id'] }}">
                            <input type="hidden" name="quantity" value="1">
                            <button type="submit" class="pd-add-btn" data-add-product>
                                <x-catalog-icon name="cart" />
                                <span>Tambah ke keranjang</span>
                            </button>
                        </form>
                    @else
                        <div class="pd-member-actions">
                            <button type="button" class="pd-add-btn" data-add-product disabled>
                                <x-catalog-icon name="cart" />
                                <span>Tambah ke keranjang</span>
                            </button>
                            <div class="pc-quantity pd-stepper" data-product-quantity hidden>
                                <button type="button" data-change-quantity="-1" aria-label="Kurangi {{ $product['display_name'] }}">&minus;</button>
                                <output data-quantity-value aria-label="Jumlah {{ $product['display_name'] }}">0</output>
                                <button type="button" data-change-quantity="1" aria-label="Tambah {{ $product['display_name'] }}">+</button>
                            </div>
                            <a class="pd-cart-link" href="{{ route('cart.index') }}" data-detail-cart-link hidden>Lihat keranjang <span aria-hidden="true">&rarr;</span></a>
                        </div>
                    @endguest
                </div>

                @endif

                <div class="pd-navigation">
                    <a class="pd-back-link" href="{{ route('products.index') }}"><span aria-hidden="true">&larr;</span> Kembali ke katalog</a>
                </div>
            </div>
        </section>

        @if ($relatedProducts->isNotEmpty())
            <section class="pd-related" aria-labelledby="related-products-title">
                <div class="pd-related__header">
                    <h2 id="related-products-title">Produk <span>terkait</span></h2>
                    @if ($product['category'] && $product['category_label'])
                        <a href="{{ route('products.index', ['kategori' => $product['category']]) }}">Lihat semua {{ $product['category_label'] }} <span aria-hidden="true">&rarr;</span></a>
                    @endif
                </div>
                <div class="pc-product-grid">
                    @foreach ($relatedProducts as $relatedProduct)
                        <x-product-card :product="$relatedProduct" :index="$loop->index" />
                    @endforeach
                </div>
            </section>
        @endif

        <div class="pc-toast" role="status" aria-live="polite" data-cart-toast hidden>Masuk keranjang</div>
        <a class="pc-mobile-cart" href="{{ route('cart.index') }}" aria-label="Buka keranjang" data-mobile-cart hidden>
            <x-catalog-icon name="bag" />
            <span><strong data-mobile-cart-count>0 barang</strong><span aria-hidden="true"> &middot; </span><span data-mobile-cart-total>Rp 0</span></span>
        </a>
    </main>
@endsection
