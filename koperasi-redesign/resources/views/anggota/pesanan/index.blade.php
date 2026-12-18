@extends('layouts.anggota')

@section('member-content')
    @include('anggota.partials.simpanan-styles')
    @include('anggota.partials.pesanan-styles')

    <div class="member-shell page-width">
        <x-anggota.sidebar active="pesanan" />

        <div class="member-main member-orders">
            <x-anggota.page-header
                eyebrow="PESANAN"
                title="Data riwayat"
                accent="order"
                subtitle="Daftar belanja Anda di Def.MART."
            />

            @fragment('orders-table')
            @if ($paginator->total() === 0 && ! request()->filled('status'))
                <section class="member-table-card" data-member-region="orders-table" aria-labelledby="orders-empty-title">
                    <h2 class="member-table-card__title" id="orders-empty-title">Belum ada pesanan.</h2>
                    <p class="member-orders__empty-description">
                        Yuk, mulai belanja di Def.MART dan cek status pesanan Anda di sini.
                    </p>
                    <a class="member-table-action" data-orders-shop href="{{ route('products.index') }}">Mulai belanja</a>
                </section>
            @else
                <x-anggota.data-table
                    table-id="orders-table"
                    realtime-region="orders-table"
                    caption="Data riwayat order"
                    :columns="$columns"
                    :rows="$rows"
                    :paginator="$paginator"
                    empty-text="Belum ada pesanan."
                    :container-min-width="960"
                    stack-mobile
                    table-class="member-orders-table"
                />
            @endif
            @endfragment
        </div>
    </div>
@endsection
