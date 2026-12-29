@props(['tableId', 'caption', 'columns', 'rows', 'emptyText' => 'Belum ada data.', 'title' => null, 'stackMobile' => false, 'showControls' => true, 'footerRows' => [], 'tableClass' => '', 'paginator' => null, 'containerMinWidth' => null, 'stackLayout' => null, 'realtimeRegion' => null])

@if ($containerMinWidth !== null)
    <style>
        @container member-table (max-width: {{ (int) $containerMinWidth - 1 }}px) {
            .member-table-card[data-table-container="{{ $tableId }}"] .member-table,
            .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody,
            .member-table-card[data-table-container="{{ $tableId }}"] .member-table tfoot {
                display: block;
                width: 100%;
            }

            .member-table-card[data-table-container="{{ $tableId }}"] .member-table thead {
                display: none;
            }

            .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                grid-template-areas: none;
                margin-bottom: 12px;
                padding: 8px;
                border: 1px solid #e8eee6;
                border-radius: 20px;
                background: #fff;
            }

            .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td {
                display: flex;
                grid-area: auto;
                min-width: 0;
                min-height: 56px;
                flex-direction: column;
                align-items: flex-start;
                justify-content: center;
                gap: 5px;
                padding: 10px 12px;
                border-bottom: 0;
                overflow-wrap: anywhere;
                text-align: left;
            }

            .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td::before {
                color: #64746a;
                content: attr(data-label);
                font-size: .72rem;
                font-weight: 600;
                line-height: 1.25;
                text-align: left;
            }

            .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="action"] {
                grid-column: 1 / -1;
                align-items: stretch;
                border-top: 1px solid #edf1eb;
            }

            .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="action"]::before,
            .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="number"] {
                display: none;
            }

            .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-empty] {
                display: block;
                margin: 0;
                padding: 0;
                border: 0;
                background: transparent;
            }

            .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-empty] td {
                display: block;
                min-height: 110px;
                text-align: center;
            }

            .member-table-card[data-table-container="{{ $tableId }}"] .member-table tfoot tr {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                padding: 12px;
                border-radius: 16px;
                background: #edf7dd;
            }

            .member-table-card[data-table-container="{{ $tableId }}"] .member-table tfoot th {
                flex: 1;
                text-align: left;
            }

            .member-table-card[data-table-container="{{ $tableId }}"] .member-table tfoot td {
                padding: 0;
                border: 0;
            }

            .member-table-card[data-table-container="{{ $tableId }}"] .member-table tfoot td.member-table__footer-empty {
                display: none;
            }

            @if ($stackLayout === 'loan-history')
                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] {
                    grid-template-areas:
                        "application_number status"
                        "loan_type date"
                        "total term"
                        "remaining remaining"
                        "action action";
                    gap: 0 8px;
                    padding: 8px 12px;
                }

                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td {
                    display: grid;
                    align-content: start;
                    gap: 5px;
                    padding: 12px 8px;
                }

                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="number"] {
                    position: absolute;
                    width: 1px;
                    height: 1px;
                    padding: 0;
                    overflow: hidden;
                    clip: rect(0, 0, 0, 0);
                    clip-path: inset(50%);
                    white-space: nowrap;
                }

                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="application_number"] {
                    grid-area: application_number;
                    font-weight: 700;
                    overflow-wrap: anywhere;
                }

                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="status"] {
                    grid-area: status;
                    justify-items: end;
                    align-content: start;
                }

                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="status"]::before {
                    content: none;
                }

                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="loan_type"] {
                    grid-area: loan_type;
                }

                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="date"] {
                    grid-area: date;
                }

                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="total"] {
                    grid-area: total;
                }

                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="term"] {
                    grid-area: term;
                    font-weight: 400;
                    white-space: normal;
                }

                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="remaining"] {
                    grid-area: remaining;
                }

                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="action"] {
                    grid-area: action;
                    align-items: stretch;
                    padding: 12px 8px 4px;
                }
            @endif
        }

        @if ($stackLayout === 'loan-history')
            @container member-table (min-width: 640px) and (max-width: {{ (int) $containerMinWidth - 1 }}px) {
                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="action"] {
                    justify-items: end;
                }

                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="action"] .member-table-action {
                    width: auto;
                }
            }

            @container member-table (max-width: 639px) {
                .member-table-card[data-table-container="{{ $tableId }}"] .member-table tbody tr[data-table-row] td[data-column="action"] .member-table-action {
                    width: 100%;
                }
            }
        @endif
    </style>
@endif

<section
    @class([
        'member-table-card',
        'member-reveal',
        '@container/member-table' => $containerMinWidth !== null,
        'member-table-card--container-query' => $containerMinWidth !== null,
    ])
    data-reveal
    @if ($realtimeRegion !== null) data-member-region="{{ $realtimeRegion }}" @endif
    @if ($containerMinWidth !== null) data-table-container="{{ $tableId }}" data-table-min-width="{{ $containerMinWidth }}" @endif
    @if ($stackLayout !== null) data-stack-layout="{{ $stackLayout }}" @endif
    @if ($showControls && $paginator === null) data-member-table="{{ $tableId }}" @endif
>
    @if ($title !== null)
        <h2 class="member-table-card__title">{{ $title }}</h2>
    @endif
    @if ($showControls)
        @if ($paginator !== null)
            <x-anggota.server-table-controls :table-id="$tableId" :paginator="$paginator" position="top" />
        @else
            <x-anggota.table-controls :table-id="$tableId" :total="count($rows)" position="top" />
        @endif
    @endif
    <div class="member-table-wrap{{ $stackMobile ? ' member-form-table-wrap' : '' }}">
        <table @class(['member-table', 'member-table--compact', 'member-table--stack-mobile' => $stackMobile, 'member-table--container-responsive' => $containerMinWidth !== null, $tableClass])>
            <caption class="member-sr-only">{{ $caption }}</caption>
            <thead>
                <tr>
                    @foreach ($columns as $column)
                        <th scope="col" class="member-table__{{ $column['align'] ?? 'left' }}">{{ $column['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody data-table-body>
                @forelse ($rows as $row)
                    <tr data-table-row>
                        @foreach ($columns as $column)
                            @php
                                $key = $column['key'];
                                $align = $column['align'] ?? 'left';
                            @endphp
                            <td
                                @class([
                                    'member-table__'.$align,
                                    'member-table__nowrap' => ! empty($column['nowrap']) || ! empty($row['nowrap'][$key]) || in_array($column['format'] ?? null, ['badge', 'currency', 'date'], true),
                                    'member-table__numeric' => ! empty($row['numeric'][$key]),
                                ])
                                data-column="{{ $key }}"
                                @if ($stackMobile || $containerMinWidth !== null) data-label="{{ $column['label'] }}" @endif
                            >
                                @if ($key === 'action')
                                    @if (! empty($row['action_links']))
                                        <div class="member-table-actions">
                                            @foreach ($row['action_links'] as $action)
                                                <a
                                                    @class(['member-table-action', $column['action_class'] ?? ''])
                                                    href="{{ $action['url'] }}"
                                                    aria-label="{{ $action['aria_label'] }}"
                                                    @if (! empty($action['target'])) target="{{ $action['target'] }}" rel="{{ $action['rel'] ?? 'noopener' }}" @endif
                                                >
                                                    <span>{{ $action['label'] }}</span>
                                                </a>
                                            @endforeach
                                        </div>
                                    @elseif (! empty($row['action_url']))
                                        <a
                                            @class(['member-table-action', $column['action_class'] ?? ''])
                                            href="{{ $row['action_url'] }}"
                                            aria-label="{{ $row['action_aria_label'] }}"
                                            @if (! empty($row['action_target'])) target="{{ $row['action_target'] }}" rel="{{ $row['action_rel'] ?? 'noopener' }}" @endif
                                        >
                                            @if (($column['action_icon'] ?? null) === 'pdf')
                                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6.5 3.75h7l4 4v12.5H6.5a2 2 0 0 1-2-2V5.75a2 2 0 0 1 2-2Zm7 0v4h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M7.5 15.5h1.7a1.2 1.2 0 0 0 0-2.4H7.5v4m5-4v4h1a2 2 0 0 0 0-4h-1Zm4 4v-4h2.5m-2.5 2h2" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            @else
                                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="10.8" cy="10.8" r="6.3" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="m15.5 15.5 4.2 4.2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                                            @endif
                                            <span>{{ $column['action_label'] ?? 'Lihat detail' }}</span>
                                        </a>
                                    @elseif (! empty($row['action_text']))
                                        <span>{{ $row['action_text'] }}</span>
                                    @endif
                                @elseif (($column['format'] ?? null) === 'currency')
                                    @if (is_numeric($row[$key] ?? null))
                                        <span class="member-table__amount">Rp {{ number_format((float) $row[$key], 0, ',', '.') }}</span>
                                    @elseif (($row[$key] ?? null) === '-')
                                        -
                                    @endif
                                @elseif (($column['format'] ?? null) === 'badge')
                                    @isset($column['badge_view'])
                                        @include($column['badge_view'], ['status' => $row[$key]])
                                    @else
                                        <x-anggota.badge>{{ $row[$key] }}</x-anggota.badge>
                                    @endisset
                                @elseif (($column['format'] ?? null) === 'date')
                                    {{ \Illuminate\Support\Carbon::parse($row[$key])->locale('id')->translatedFormat($column['date_format'] ?? 'j F Y') }}
                                @elseif ($key === 'nip')
                                    <x-anggota.masked-id :value="$row[$key]" />
                                @elseif ($key === 'application_number' || ! empty($column['identifier']) || ! empty($row['identifier'][$key]))
                                    <span class="member-table__code" title="{{ $row[$key] }}">{{ $row[$key] }}</span>
                                @else
                                    {{ $row[$key] }}{{ $column['suffix'] ?? '' }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr data-table-empty>
                        <td colspan="{{ count($columns) }}">{{ $emptyText }}</td>
                    </tr>
                @endforelse
            </tbody>
            @if ($footerRows !== [])
                <tfoot>
                    @foreach ($footerRows as $footerRow)
                        <tr class="{{ $footerRow['class'] ?? '' }}">
                            @foreach ($columns as $columnIndex => $column)
                                @php
                                    $key = $column['key'];
                                    $labelSpan = $footerRow['label_span'] ?? 1;
                                @endphp
                                @if ($columnIndex === 0)
                                    <th scope="row" colspan="{{ $labelSpan }}" class="member-table__{{ $column['align'] ?? 'left' }}">
                                        {{ $footerRow['label'] ?? $footerRow[$key] ?? '' }}
                                    </th>
                                @elseif ($columnIndex >= $labelSpan)
                                    <td
                                        @class([
                                            'member-table__'.($column['align'] ?? 'left'),
                                            'member-table__footer-empty' => empty($footerRow[$key] ?? null),
                                        ])
                                        data-column="{{ $key }}"
                                    >
                                        @if (($column['format'] ?? null) === 'currency' && is_numeric($footerRow[$key] ?? null))
                                            <span class="member-table__amount">Rp {{ number_format((float) $footerRow[$key], 0, ',', '.') }}</span>
                                        @else
                                            {{ $footerRow[$key] ?? '' }}
                                        @endif
                                    </td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tfoot>
            @endif
        </table>
    </div>
    @if ($showControls)
        @if ($paginator !== null)
            <x-anggota.server-table-controls :table-id="$tableId" :paginator="$paginator" position="bottom" />
        @else
            <x-anggota.table-controls :table-id="$tableId" :total="count($rows)" position="bottom" />
        @endif
    @endif
</section>
