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
            <x-anggota.data-table
                realtime-region="orders-table"
                table-id="orders-table"
                caption="Data riwayat order"
                :columns="$columns"
                :rows="$rows"
                :paginator="$paginator"
                empty-text="Belum ada pesanan."
                :container-min-width="960"
                stack-mobile
                table-class="member-orders-table"
            />
            @endfragment
        </div>
    </div>
@endsection
