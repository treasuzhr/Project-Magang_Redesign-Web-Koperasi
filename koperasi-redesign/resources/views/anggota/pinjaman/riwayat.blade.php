@extends('layouts.anggota')

@section('member-content')
    @include('anggota.partials.pinjaman-styles')
    @include('anggota.pinjaman.riwayat-styles')

    <div class="member-shell page-width">
        <x-anggota.sidebar active="pinjaman" />

        <div class="member-main">
            <x-anggota.page-header
                eyebrow="Pinjaman"
                title="Riwayat"
                accent="pinjaman"
                subtitle="Status dan riwayat pinjaman Anda."
            >
                <x-slot:actions>
                    <x-anggota.back-button :href="route('anggota.pinjaman.index')" />
                </x-slot:actions>
            </x-anggota.page-header>

            @if (session('status'))
                <x-anggota.info-box>{{ session('status') }}</x-anggota.info-box>
            @endif

            @fragment('loan-history')
            @php
                // TODO: sambungkan ke data asli.
                $loanTypeNames = [
                    'toko' => 'Toko',
                    'usp' => 'Unit Simpan Pinjam',
                    'usipa' => 'Unit Simpan Pinjam',
                    'usp khusus' => 'Unit Simpan Pinjam Khusus',
                    'usipa khusus' => 'Unit Simpan Pinjam Khusus',
                    'usipa_khusus' => 'Unit Simpan Pinjam Khusus',
                    'usipasus' => 'Unit Simpan Pinjam Khusus',
                ];
                $displayRows = array_map(function (array $row) use ($loanTypeNames): array {
                    $row['loan_type'] = $loanTypeNames[strtolower(trim($row['loan_type']))] ?? $row['loan_type'];

                    return $row;
                }, $rows);
            @endphp
            <section class="member-table-card loan-history-region" data-member-region="loan-history" data-stack-layout="loan-history" aria-labelledby="loan-history-title">
                <h2 class="member-table-card__title" id="loan-history-title">Riwayat Pinjaman</h2>
                <x-anggota.server-table-controls table-id="loan-history-table" :paginator="$paginator" position="top" />

                <div class="loan-history-table-view">
                    <x-anggota.data-table
                        table-id="loan-history-table"
                        caption="Riwayat pinjaman anggota"
                        :columns="$columns"
                        :rows="$displayRows"
                        :show-controls="false"
                        empty-text="Belum ada riwayat pinjaman."
                        table-class="loan-history-table"
                    />
                </div>

                <div class="loan-history-cards">
                    @forelse ($displayRows as $row)
                        @include('anggota.pinjaman.kartu-riwayat', ['row' => $row])
                    @empty
                        <p class="loan-history-empty">Belum ada riwayat pinjaman.</p>
                    @endforelse
                </div>
                <x-anggota.server-table-controls table-id="loan-history-table" :paginator="$paginator" position="bottom" />
            </section>
            @endfragment
        </div>
    </div>
@endsection
