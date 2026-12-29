<style>
    .member-table--compact .member-table__code {
        display: block;
        max-width: 100%;
        min-width: 0;
        overflow: hidden;
        font-size: 13px;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    :where(.member-table--compact .member-badge) {
        display: inline-flex;
        min-height: 30px;
        align-items: center;
        padding: 5px 11px;
        border-radius: 999px;
        background: #edf7dd;
        color: #214b34;
        font-size: .8rem;
        font-weight: 700;
        white-space: nowrap;
    }

    @container member-table (max-width: 839px) {
        .loan-history-table .member-badge {
            max-width: 100%;
            overflow-wrap: anywhere;
            white-space: normal;
        }
    }

    @media (min-width: 1024px) {
        .member-table--compact {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 13px;
        }

        .member-table--compact :is(thead, tbody, tfoot) > tr > :is(th, td) {
            padding: 10px 6px;
        }

        .member-table--compact thead > tr > th {
            background: #edf7dd;
            color: #173d2b;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .035em;
            overflow-wrap: normal;
            text-align: left;
            text-transform: uppercase;
        }

        .member-table--compact thead > tr > th:first-child {
            border-start-start-radius: 14px;
        }

        .member-table--compact thead > tr > th:last-child {
            border-start-end-radius: 14px;
        }

        .member-table--compact tbody > tr > td {
            vertical-align: middle;
        }

        .member-table--compact tbody > tr:hover:not([data-table-empty], [data-withdrawal-empty]) > td {
            background: #f7faf4;
        }

        .member-table--compact td:is(.member-table__nowrap, .member-table__right, [data-column="date"], [data-column="paid_date"]) {
            white-space: nowrap;
        }

        .member-table--compact td.member-table__numeric {
            text-align: right;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .member-table--compact tbody .member-table-actions {
            gap: 4px;
        }

        .member-table--compact tbody .member-table-action {
            min-height: 30px;
            gap: 4px;
            padding: 4px 6px;
            border-color: #d7e3d2;
            color: #214b34;
            font-size: 12px;
        }

        .member-table--compact tbody .member-table-action svg {
            width: 13px;
            height: 13px;
            flex-basis: 13px;
        }

        .loan-installments-table th:nth-child(1) { width: 72px; }
        .loan-installments-table th:nth-child(2) { width: 108px; }
        .loan-installments-table th:nth-child(6) { width: 112px; }
        .loan-installments-table th:nth-child(7) { width: 132px; }

        @container member-table (min-width: 780px) {
            :is(.loan-active-table, .loan-history-table) th:nth-child(1) { width: 76px; }
            :is(.loan-active-table, .loan-history-table) th:nth-child(2) { width: 32px; }
            :is(.loan-active-table, .loan-history-table) th:nth-child(3) { width: 14%; }
            :is(.loan-active-table, .loan-history-table) th:nth-child(5),
            :is(.loan-active-table, .loan-history-table) th:nth-child(7) { width: 104px; }
            :is(.loan-active-table, .loan-history-table) th:nth-child(6) { width: 62px; }
            .loan-active-table th:nth-child(8) { width: 90px; }
            :is(.loan-active-table, .loan-history-table) th:nth-child(9) { width: 91px; }
        }

        @container member-table (min-width: 840px) {
            .loan-history-table th:nth-child(3) { width: 11%; }
            .loan-history-table th:nth-child(8) { width: 252px; }

            .loan-history-table .member-badge {
                padding-inline: 8px;
                font-size: 11px;
            }
        }
    }
</style>
