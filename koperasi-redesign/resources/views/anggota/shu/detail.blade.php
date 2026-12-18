@extends('layouts.anggota')

@section('member-content')
    @include('anggota.partials.simpanan-styles')
    @include('anggota.partials.shu-styles')

    <div class="member-shell page-width shu-page">
        <x-anggota.sidebar active="shu" />

        <div class="member-main">
            <x-anggota.page-header
                eyebrow="SHU"
                title="Detail"
                accent="SHU"
                suffix="tahun"
                :accent-suffix="$tahun"
            >
                <x-slot:actions>
                    <x-anggota.back-button :href="route('anggota.shu.index')" />
                </x-slot:actions>
            </x-anggota.page-header>

            <section class="member-table-card shu-breakdown" aria-labelledby="shu-breakdown-title">
                <h2 class="member-table-card__title" id="shu-breakdown-title">Rincian SHU</h2>
                <div class="shu-breakdown__total">
                    <span>{{ $totalRows[0]['label'] }}</span>
                    <strong>Rp {{ number_format($totalRows[0]['shu'], 0, ',', '.') }}</strong>
                </div>
                <div class="shu-breakdown__grid">
                    @foreach ($rows as $row)
                        <section class="shu-breakdown__item">
                            <h3>{{ $row['type'] }}</h3>
                            <dl>
                                @if ($row['amount'] !== null)
                                    <div>
                                        <dt>Jumlah</dt>
                                        <dd>Rp {{ number_format($row['amount'], 0, ',', '.') }}</dd>
                                    </div>
                                @endif
                                <div>
                                    <dt>Jml. SHU</dt>
                                    <dd>{{ is_numeric($row['shu']) ? 'Rp '.number_format($row['shu'], 0, ',', '.') : $row['shu'] }}</dd>
                                </div>
                            </dl>
                        </section>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
@endsection
