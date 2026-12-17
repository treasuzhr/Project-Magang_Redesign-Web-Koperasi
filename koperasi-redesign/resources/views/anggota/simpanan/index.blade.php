@extends('layouts.anggota')

@section('member-content')
    @include('anggota.partials.simpanan-styles')

    <div class="member-shell page-width">
        <x-anggota.sidebar active="simpanan" />

        <div class="member-main">
            <x-anggota.page-header
                eyebrow="Simpanan"
                :title="$headingPrefix"
                :accent="$headingAccent"
                :subtitle="$subtitle"
            />

            <x-anggota.tabs :tabs="$tabs" />

            @if ($savingsSummary !== null)
                @fragment('savings-summary')
                <x-anggota.savings-summary
                    data-member-region="savings-summary"
                    :label="$savingsSummary['label']"
                    :value="$savingsSummary['value']"
                    :note="$savingsSummary['note']"
                />
                @endfragment
            @endif

            @if ($jenis === 'tarik')
                @include('anggota.partials.simpanan-tarik')
            @else
                @if ($jenis === 'sukarela')
                    <style>
                        @container member-table (max-width: 779px) {
                            .member-table-card[data-table-container="savings-table"] .member-table__amount {
                                white-space: normal;
                                overflow-wrap: anywhere;
                            }
                        }
                    </style>
                @endif

                @fragment('savings-table')
                <x-anggota.data-table
                    realtime-region="savings-table"
                    table-id="savings-table"
                    :caption="'Riwayat simpanan '.$jenisLabel"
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
