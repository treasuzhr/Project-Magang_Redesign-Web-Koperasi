@extends('layouts.anggota')

@section('member-content')
    @include('anggota.partials.simpanan-styles')

    <div class="member-shell page-width">
        <x-anggota.sidebar active="simpanan" />

        <div class="member-main">
            <x-anggota.page-header
                :eyebrow="'Simpanan '.$jenisLabel"
                title="Detail tahun"
                :accent="$tahun"
            >
                <x-slot:actions>
                    <x-anggota.back-button :href="$backUrl" />
                </x-slot:actions>
            </x-anggota.page-header>

            @if ($jenis === 'sukarela' && $detailSummary !== null)
                <style>
                    .voluntary-detail {
                        container-name: member-table;
                        container-type: inline-size;
                    }

                    .voluntary-detail__summary {
                        display: grid;
                        grid-template-columns: repeat(3, minmax(0, 1fr));
                        gap: 12px;
                        margin: 0 0 18px;
                        padding: 14px 16px;
                        border-radius: 16px;
                        background: #f3f6ee;
                    }

                    .voluntary-detail__summary-item {
                        min-width: 0;
                    }

                    .voluntary-detail__summary-label {
                        display: block;
                        margin-bottom: 4px;
                        color: #52635a;
                        font-size: .75rem;
                        font-weight: 600;
                    }

                    .voluntary-detail__summary-value {
                        display: block;
                        color: #15241c;
                        font-size: .98rem;
                        font-weight: 800;
                        overflow-wrap: anywhere;
                    }

                    .voluntary-detail__badge {
                        display: inline-flex;
                        min-height: 28px;
                        align-items: center;
                        padding: 4px 10px;
                        border: 1px solid transparent;
                        border-radius: 999px;
                        font-size: .78rem;
                        font-weight: 700;
                    }

                    .voluntary-detail__badge--deposit {
                        border-color: #d7e8c1;
                        background: #edf7dd;
                        color: #315b17;
                    }

                    .voluntary-detail__badge--withdrawal {
                        border-color: #f0dfaa;
                        background: #fff5d8;
                        color: #70520c;
                    }

                    .voluntary-detail__amount--withdrawal {
                        color: #70520c;
                    }

                    @container member-table (max-width: 779px) {
                        .voluntary-detail .member-table,
                        .voluntary-detail .member-table tbody {
                            display: block;
                            width: 100%;
                        }

                        .voluntary-detail .member-table thead {
                            display: none;
                        }

                        .voluntary-detail .member-table tbody tr[data-table-row] {
                            display: grid;
                            grid-template-columns: repeat(2, minmax(0, 1fr));
                            gap: 0 8px;
                            margin-bottom: 12px;
                            padding: 8px 12px;
                            border: 1px solid #e8eee6;
                            border-radius: 20px;
                            background: #fff;
                        }

                        .voluntary-detail .member-table tbody tr[data-table-row] td {
                            display: flex;
                            min-width: 0;
                            min-height: 58px;
                            flex-direction: column;
                            align-items: flex-start;
                            justify-content: center;
                            gap: 5px;
                            padding: 10px 8px;
                            border: 0;
                            overflow-wrap: anywhere;
                            text-align: left !important;
                        }

                        .voluntary-detail .member-table tbody tr[data-table-row] td::before {
                            color: #64746a;
                            content: attr(data-label);
                            font-size: .72rem;
                            font-weight: 600;
                            line-height: 1.25;
                        }

                        .voluntary-detail .member-table tbody tr[data-table-row] td[data-column="number"] {
                            display: none;
                        }

                        .voluntary-detail .member-table tbody tr[data-table-row] td[data-column="amount"] {
                            white-space: normal;
                            overflow-wrap: anywhere;
                        }

                        .voluntary-detail .member-table tbody tr[data-table-empty] {
                            display: block;
                            margin: 0;
                            padding: 0;
                            border: 0;
                            background: transparent;
                        }

                        .voluntary-detail .member-table tbody tr[data-table-empty] td {
                            display: block;
                            min-height: 110px;
                            text-align: center !important;
                        }
                    }

                    @media (max-width: 480px) {
                        .voluntary-detail__summary {
                            gap: 8px;
                            padding: 12px 10px;
                        }

                        .voluntary-detail__summary-value {
                            font-size: .86rem;
                        }
                    }
                </style>
                @fragment('savings-detail')
                <section class="member-table-card member-reveal voluntary-detail" data-member-region="savings-detail" data-reveal aria-labelledby="voluntary-detail-title" aria-label="Detail simpanan sukarela tahun {{ $tahun }}">
                    <h2 id="voluntary-detail-title" class="member-table-card__title">Detail data</h2>
                    <div class="voluntary-detail__summary" aria-label="Ringkasan simpanan sukarela tahun {{ $tahun }}">
                        <div class="voluntary-detail__summary-item">
                            <span class="voluntary-detail__summary-label">Setoran</span>
                            <strong class="voluntary-detail__summary-value">{{ $detailSummary['deposits'] }}</strong>
                        </div>
                        <div class="voluntary-detail__summary-item">
                            <span class="voluntary-detail__summary-label">Penarikan</span>
                            <strong class="voluntary-detail__summary-value">{{ $detailSummary['withdrawals'] }}</strong>
                        </div>
                        <div class="voluntary-detail__summary-item">
                            <span class="voluntary-detail__summary-label">Selisih tahun ini</span>
                            <strong class="voluntary-detail__summary-value">{{ $detailSummary['net'] }}</strong>
                        </div>
                    </div>
                    <x-anggota.server-table-controls table-id="savings-detail-table" :paginator="$paginator" position="top" />
                    <div class="member-table-wrap">
                        <table class="member-table member-table--compact" aria-label="Transaksi simpanan sukarela tahun {{ $tahun }}">
                            <caption class="member-sr-only">Transaksi simpanan sukarela tahun {{ $tahun }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col" class="member-table__center">No.</th>
                                    <th scope="col">Bulan</th>
                                    <th scope="col">Jenis</th>
                                    <th scope="col">Tanggal</th>
                                    <th scope="col" class="member-table__right">Jumlah</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rows as $row)
                                    <tr data-table-row>
                                        <td class="member-table__center" data-column="number" data-label="No.">{{ $row['number'] }}</td>
                                        <td data-column="month" data-label="Bulan">{{ $row['month'] }}</td>
                                        <td data-column="type" data-label="Jenis">
                                            <x-anggota.badge @class([
                                                'voluntary-detail__badge',
                                                'voluntary-detail__badge--withdrawal' => $row['type'] === 'tarik',
                                                'voluntary-detail__badge--deposit' => $row['type'] === 'setor',
                                            ])>{{ $row['type_label'] }}</x-anggota.badge>
                                        </td>
                                        <td data-column="date" data-label="Tanggal">
                                            <time datetime="{{ $row['date'] }}">{{ \Illuminate\Support\Carbon::parse($row['date'])->locale('id')->translatedFormat('j M Y') }}</time>
                                        </td>
                                        <td @class([
                                            'member-table__right',
                                            'member-table__amount',
                                            'voluntary-detail__amount--withdrawal' => $row['type'] === 'tarik',
                                        ]) data-column="amount" data-label="Jumlah">
                                            {{ $row['formatted_amount'] }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr data-table-empty><td colspan="5">{{ $emptyText }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <x-anggota.server-table-controls table-id="savings-detail-table" :paginator="$paginator" position="bottom" />
                </section>
                @endfragment
            @else
                @fragment('savings-detail')
                <x-anggota.data-table
                    table-id="savings-detail-table"
                    realtime-region="savings-detail"
                    :caption="'Detail simpanan '.$jenisLabel.' tahun '.$tahun"
                    title="Detail data"
                    :columns="$columns"
                    :rows="$rows"
                    :paginator="$paginator"
                    :empty-text="$emptyText"
                    :container-min-width="780"
                />
                @endfragment
            @endif
        </div>
    </div>
@endsection
