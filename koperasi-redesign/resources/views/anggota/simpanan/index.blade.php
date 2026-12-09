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
                <x-anggota.savings-summary
                    :label="$savingsSummary['label']"
                    :value="$savingsSummary['value']"
                    :note="$savingsSummary['note']"
                />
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

                <x-anggota.data-table
                    table-id="savings-table"
                    :caption="'Riwayat simpanan '.$jenisLabel"
                    :columns="$columns"
                    :rows="$rows"
                    :paginator="$paginator"
                    :empty-text="$emptyText"
                    :container-min-width="780"
                />
            @endif
        </div>
    </div>
@endsection
