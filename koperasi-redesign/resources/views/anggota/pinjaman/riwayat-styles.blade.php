<style>
    .loan-history-region {
        container: member-table / inline-size;
    }

    .loan-history-table-view > .member-table-card {
        padding: 0;
        background: transparent;
        box-shadow: none;
    }

    .loan-history-table-view :is([data-column="total"], [data-column="remaining"], [data-column="date"]) {
        white-space: nowrap;
    }

    .loan-history-cards {
        display: none;
    }

    @container member-table (width < 1000px) {
        .loan-history-table-view {
            display: none;
        }

        .loan-history-cards {
            display: grid;
            gap: 16px;
            margin-bottom: 20px;
        }
    }

    .loan-history-empty {
        margin: 0;
        padding: 24px 16px;
        color: #52635a;
        text-align: center;
    }

    .loan-history-card {
        min-width: 0;
        padding: 20px;
        border: 1px solid #e0e9dd;
        border-radius: 20px;
        background: #fff;
        color: #15241c;
        box-shadow: 0 3px 12px rgb(21 36 28 / 5%);
        text-align: left;
    }

    .loan-history-card__header {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        justify-content: space-between;
        gap: 8px 12px;
        padding-bottom: 6px;
        border-bottom: 1px solid #e8eee6;
    }

    .loan-history-card__reference {
        flex: 1 1 11rem;
        min-width: 0;
    }

    .loan-history-card__label,
    .loan-history-card dt {
        margin: 0 0 3px;
        color: #52635a;
        font-size: .8rem;
        font-weight: 600;
        line-height: 1.25;
    }

    .loan-history-card h3,
    .loan-history-card dd {
        margin: 0;
        font-size: .95rem;
        line-height: 1.3;
        overflow-wrap: anywhere;
    }

    .loan-history-card h3 {
        font-weight: 650;
    }

    .loan-history-card .loan-history-card__status {
        max-width: 100%;
        min-height: 28px;
        padding: 4px 12px;
        border-radius: 999px;
    }

    .loan-history-card .loan-history-card__status--neutral {
        background: #eef4e9;
        color: #315240;
    }

    .loan-history-card .loan-history-card__status--paid {
        background: #e7f4df;
        color: #285d2e;
    }

    .loan-history-card__facts {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        grid-template-areas:
            "type type"
            "date term"
            "total remaining";
        gap: 12px;
        margin: 8px 0 0;
    }

    .loan-history-card__facts > div { min-width: 0; }
    .loan-history-card__type { grid-area: type; }
    .loan-history-card__date { grid-area: date; }
    .loan-history-card__total { grid-area: total; }
    .loan-history-card__term { grid-area: term; }
    .loan-history-card__remaining { grid-area: remaining; }

    .loan-history-card__total dd,
    .loan-history-card__remaining dd {
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }

    .loan-history-card__footer {
        display: flex;
        justify-content: flex-end;
        margin-top: 16px;
    }

    .loan-history-card__detail {
        display: inline-flex;
        width: 100%;
        min-height: 40px;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 8px 16px;
        border: 1px solid #d7e3d2;
        border-radius: 999px;
        background: #fff;
        color: #214b34;
        font-size: .875rem;
        font-weight: 700;
        text-decoration: none;
    }

    .loan-history-card__detail:hover {
        background: #edf7dd;
    }

    .loan-history-card__detail:focus-visible {
        outline: 2px solid #527d28;
        outline-offset: 2px;
    }

    .loan-history-card__detail svg {
        flex: 0 0 18px;
        width: 18px;
        height: 18px;
    }

    @container member-table (width >= 520px) {
        .loan-history-card__facts {
            grid-template-columns: minmax(0, 1.35fr) repeat(2, minmax(0, 1fr));
            grid-template-areas:
                "type date term"
                "total remaining .";
        }

        .loan-history-card__date time { white-space: nowrap; }
        .loan-history-card__detail { width: auto; }
    }

    @container member-table (width >= 900px) {
        .loan-history-card__facts {
            grid-template-columns: minmax(0, 1.65fr) minmax(0, 1.2fr) minmax(0, 1fr) minmax(0, .65fr) minmax(0, 1fr);
            grid-template-areas: "type date total term remaining";
        }
    }

    @media (hover: hover) {
        .loan-history-card:hover { box-shadow: 0 6px 16px rgb(21 36 28 / 8%); }
    }

    @media (hover: hover) and (prefers-reduced-motion: no-preference) {
        .loan-history-card { transition: transform .18s ease; }
        .loan-history-card:hover { transform: translateY(-2px); }
    }
</style>
