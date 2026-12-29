@extends('layouts.anggota')

@section('member-content')
    @include('anggota.partials.simpanan-styles')
    @include('anggota.partials.pesanan-styles')

    <div class="member-shell page-width">
        <x-anggota.sidebar active="pesanan" />

        <div class="member-main member-order-detail">
            <x-anggota.page-header
                eyebrow="PESANAN"
                title="Detail"
                accent="order"
                :subtitle="'Order tanggal '.$order['date'].'.'"
            >
                <x-slot:actions>
                    <x-anggota.back-button :href="route('anggota.pesanan.index')" />
                </x-slot:actions>
            </x-anggota.page-header>

            @if (session('status'))
                <x-anggota.info-box>{{ session('status') }}</x-anggota.info-box>
            @endif
            @error('status')
                <x-anggota.info-box role="alert">{{ $message }}</x-anggota.info-box>
            @enderror
            @if (session('checkout.clear_cart'))
                <span hidden data-checkout-success></span>
            @endif

            @fragment('order-status')
            <x-anggota.info-box data-member-region="order-status">
                Status: @include('anggota.pesanan.status-badge', ['status' => $order['status']])
            </x-anggota.info-box>
            @if ($order['can_cancel'])
                <div class="member-order-cancel" data-member-region="order-cancel">
                    <button type="button" class="member-table-action member-order-cancel__danger" data-order-cancel-open
                        aria-haspopup="dialog" aria-controls="order-cancel-dialog">Batalkan pesanan</button>
                    <dialog class="member-order-cancel__dialog" id="order-cancel-dialog" aria-labelledby="order-cancel-title">
                        <h2 id="order-cancel-title">Batalkan pesanan?</h2>
                        <p>Status pesanan tanggal {{ $order['date'] }} akan berubah menjadi Batal.</p>
                        <div class="member-order-cancel__actions">
                            <form method="dialog">
                                <button type="submit" class="member-table-action" autofocus>Kembali</button>
                            </form>
                            <form method="POST" action="{{ route('anggota.pesanan.cancel', ['id' => $order['id']]) }}">
                                @csrf
                                <button type="submit" class="member-table-action member-order-cancel__danger">Ya, batalkan pesanan</button>
                            </form>
                        </div>
                    </dialog>
                </div>
            @else
                <template data-member-region="order-cancel"></template>
            @endif
            @if (!empty($order['completed_date']))
                <x-anggota.info-box data-member-region="order-completed">Selesai pada: {{ $order['completed_date'] }}</x-anggota.info-box>
            @else
                <template data-member-region="order-completed"></template>
            @endif
            @endfragment

            @if ($order['items'] !== [])
                <section class="member-table-card member-reveal" data-reveal aria-labelledby="order-items-title">
                    <h2 id="order-items-title" class="member-sr-only">Detail barang order</h2>
                    <div class="member-table-wrap">
                        <table class="member-order-items member-table--compact">
                            <caption class="member-sr-only">Barang pada order tanggal {{ $order['date'] }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Nama produk</th>
                                    <th scope="col" class="member-table__right">Harga</th>
                                    <th scope="col" class="member-table__center">Jumlah</th>
                                    <th scope="col" class="member-table__right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($order['items'] as $item)
                                    <tr>
                                        <td class="member-order-items__product" data-label="Nama produk">
                                            <div class="member-order-items__product-content">
                                                <div class="member-order-items__thumbnail" aria-hidden="true">
                                                    <img src="{{ $item['image'] }}" alt="" width="60" height="60" loading="lazy">
                                                </div>
                                                <span>{{ $item['name'] }}</span>
                                            </div>
                                        </td>
                                        <td class="member-table__right" data-label="Harga">
                                            Rp {{ number_format($item['price'], 0, ',', '.') }}
                                        </td>
                                        <td class="member-table__center" data-label="Jumlah">{{ $item['quantity'] }}</td>
                                        <td class="member-table__right member-order-items__total" data-label="Total">
                                            Rp {{ number_format($item['total'], 0, ',', '.') }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th colspan="3" scope="row">Total pesanan</th>
                                    <td class="member-table__right">Rp {{ number_format($order['total'], 0, ',', '.') }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </section>
            @else
                <section class="member-table-card member-order-empty member-reveal" data-reveal>
                    <p>Detail belum tersedia.</p>
                </section>
            @endif
        </div>
    </div>
@endsection
