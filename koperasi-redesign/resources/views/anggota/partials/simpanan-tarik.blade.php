@once
    <style>
        .withdrawal-grid {
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
            align-items: start;
            gap: 20px;
        }

        .withdrawal-card {
            min-width: 0;
            padding: 24px;
            border-radius: 30px;
            background: #fff;
            box-shadow: 0 14px 28px rgba(21, 36, 28, .06);
            transition: transform .24s ease;
        }

        .withdrawal-card > .member-table-controls--bottom {
            margin-top: 18px;
        }

        .withdrawal-card:hover {
            transform: translateY(-3px);
        }

        .withdrawal-card__title {
            margin: 0;
            color: #15241c;
            font-family: 'Bricolage Grotesque', sans-serif;
            font-size: 1.35rem;
            font-weight: 700;
            letter-spacing: -.03em;
        }

        .withdrawal-card__description {
            margin: 7px 0 20px;
            color: #52635a;
            font-size: .9rem;
            line-height: 1.5;
        }

        .withdrawal-balance {
            margin-block: 14px 22px;
            padding: 18px;
            border-radius: 20px;
            background: #edf7dd;
        }

        .withdrawal-form:has(option[value="sukarela"]:checked) [data-balance-source="sukarela_nabung"],
        .withdrawal-form:has(option[value="sukarela_nabung"]:checked) [data-balance-source="sukarela"] {
            display: none;
        }

        .withdrawal-balance__label {
            margin: 0 0 6px;
            color: #527d28;
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .12em;
        }

        .withdrawal-balance__amount {
            display: block;
            color: #0e3b2b;
            font-family: 'Bricolage Grotesque', sans-serif;
            font-size: clamp(1.7rem, 3vw, 2rem);
            font-weight: 700;
            letter-spacing: -.04em;
            line-height: 1.2;
            overflow-wrap: anywhere;
        }

        .withdrawal-form .loan-field__label {
            display: block;
            margin-bottom: 8px;
            color: #25382d;
            font-size: .9rem;
            font-weight: 700;
        }

        .withdrawal-form .loan-field__input-wrap {
            position: relative;
            display: flex;
            min-height: 50px;
            align-items: center;
        }

        .withdrawal-form .loan-field__control {
            width: 100%;
            min-width: 0;
            min-height: 50px;
            padding: 12px 14px 12px 48px;
            border: 1px solid #cfdacd;
            border-radius: 14px;
            outline: none;
            background: #fff;
            color: #15241c;
            font: inherit;
            font-variant-numeric: tabular-nums;
        }

        .withdrawal-form .loan-field__control:focus {
            border-color: #6a9632;
            box-shadow: 0 0 0 3px rgba(106, 150, 50, .2);
        }

        .withdrawal-form select.loan-field__control {
            padding-inline: 14px;
        }

        .withdrawal-form .loan-field__control.is-invalid {
            border-color: #b42318;
        }

        .withdrawal-form .loan-field__affix--prefix {
            position: absolute;
            z-index: 1;
            left: 15px;
            color: #52635a;
            font-size: .9rem;
            font-weight: 700;
            pointer-events: none;
        }

        .withdrawal-form .loan-field__help,
        .withdrawal-form .loan-field__error {
            margin: 7px 0 0;
            font-size: .8rem;
            line-height: 1.4;
        }

        .withdrawal-form .loan-field__help {
            color: #52635a;
        }

        .withdrawal-form .loan-field__error {
            color: #b42318;
            font-weight: 600;
        }

        .withdrawal-fill {
            display: inline-flex;
            min-height: 44px;
            align-items: center;
            margin-top: 6px;
            padding: 8px 0;
            border: 0;
            border-radius: 999px;
            background: transparent;
            color: #396522;
            font: inherit;
            font-size: .84rem;
            font-weight: 700;
            text-align: left;
            cursor: pointer;
        }

        .withdrawal-fill:hover,
        .withdrawal-fill:focus-visible {
            background: #edf7dd;
        }

        .withdrawal-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 18px;
        }

        .withdrawal-button {
            display: inline-flex;
            min-width: 150px;
            min-height: 48px;
            align-items: center;
            justify-content: center;
            padding: 11px 20px;
            border: 0;
            border-radius: 999px;
            background: #0e3b2b;
            color: #fff;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
            transition: background-color .18s ease, transform .18s ease;
        }

        .withdrawal-button:hover {
            background: #174e38;
            transform: translateY(-1px);
        }

        .withdrawal-button:disabled {
            cursor: wait;
            opacity: .7;
        }

        .withdrawal-button--secondary {
            border: 1px solid #d5dfd3;
            background: #fff;
            color: #214b34;
        }

        .withdrawal-button--secondary:hover {
            background: #edf7dd;
        }

        .withdrawal-button:focus-visible,
        .withdrawal-fill:focus-visible,
        .withdrawal-length:focus-visible,
        .withdrawal-dialog button:focus-visible {
            outline: 3px solid #86b239;
            outline-offset: 3px;
        }

        .withdrawal-notice {
            margin: 0 0 16px;
            padding: 12px 14px;
            border-radius: 14px;
            background: #edf7dd;
            color: #214b34;
            font-size: .9rem;
            font-weight: 600;
        }

        .withdrawal-table-wrap {
            container-type: inline-size;
            width: 100%;
            overflow-x: auto;
        }

        .withdrawal-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            color: #25382d;
            font-size: .9rem;
        }

        .withdrawal-table th {
            padding: 13px 10px;
            background: #edf7dd;
            color: #173d2b;
            font-size: .7rem;
            font-weight: 800;
            letter-spacing: .09em;
            text-align: left;
            text-transform: uppercase;
        }

        .withdrawal-table th:first-child {
            border-radius: 14px 0 0;
        }

        .withdrawal-table th:last-child {
            border-radius: 0 14px 0 0;
        }

        .withdrawal-table td {
            padding: 14px 10px;
            border-bottom: 1px solid #e8eee6;
            overflow-wrap: anywhere;
        }

        .withdrawal-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .withdrawal-table__number {
            width: 34px;
            text-align: center;
        }

        .withdrawal-table__amount {
            color: #15241c;
            font-weight: 700;
            text-align: right;
            font-variant-numeric: tabular-nums;
        }

        .withdrawal-table th.withdrawal-table__amount {
            text-align: right;
        }

        .withdrawal-table__amount > span,
        .withdrawal-status {
            white-space: nowrap;
        }

        .withdrawal-status {
            display: inline-flex;
            max-width: 100%;
            min-height: 30px;
            align-items: center;
            padding: 5px 10px;
            border-radius: 999px;
            font-size: .78rem;
            font-weight: 700;
        }

        .withdrawal-table td small {
            display: block;
            margin-top: 5px;
        }

        .withdrawal-status--pending {
            background: #fff3cc;
            color: #795700;
        }

        .withdrawal-status--approved {
            background: #e7f4df;
            color: #285d2e;
        }

        .withdrawal-status--rejected {
            background: #fde9e7;
            color: #9c2d25;
        }

        .withdrawal-empty {
            padding: 30px 12px !important;
            color: #52635a;
            text-align: center;
        }

        .withdrawal-empty strong {
            display: block;
            margin-bottom: 5px;
            color: #25382d;
        }

        .withdrawal-empty span {
            display: block;
            font-size: .84rem;
        }

        .withdrawal-dialog {
            width: min(440px, calc(100% - 32px));
            padding: 24px;
            border: 0;
            border-radius: 24px;
            background: #fff;
            color: #15241c;
            box-shadow: 0 24px 70px rgba(11, 34, 23, .24);
        }

        .withdrawal-dialog::backdrop {
            background: rgba(15, 34, 23, .48);
        }

        .withdrawal-dialog h3 {
            margin: 0;
            font-family: 'Bricolage Grotesque', sans-serif;
            font-size: 1.25rem;
        }

        .withdrawal-dialog p {
            margin: 10px 0 20px;
            color: #52635a;
            line-height: 1.5;
        }

        .withdrawal-dialog__actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: 8px;
        }

        @media (max-width: 900px) {
            .withdrawal-grid {
                grid-template-columns: minmax(0, 1fr);
            }
        }

        @container (max-width: 30rem) {
            .withdrawal-table,
            .withdrawal-table tbody {
                display: block;
                width: 100%;
            }

            .withdrawal-table thead {
                display: none;
            }

            .withdrawal-table tbody tr[data-withdrawal-row] {
                display: grid;
                grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
                gap: 0 8px;
                margin-bottom: 12px;
                padding: 8px;
                border: 1px solid #e8eee6;
                border-radius: 18px;
            }

            .withdrawal-table tbody tr[data-withdrawal-row] td {
                display: flex;
                min-width: 0;
                min-height: 52px;
                flex-direction: column;
                justify-content: center;
                gap: 5px;
                padding: 9px 7px;
                border: 0;
                text-align: left;
                white-space: normal;
            }

            .withdrawal-table tbody tr[data-withdrawal-row] td::before {
                color: #64746a;
                content: attr(data-label);
                font-size: .68rem;
                font-weight: 700;
                letter-spacing: .04em;
                text-align: left;
                text-transform: uppercase;
            }

            .withdrawal-table tbody tr[data-withdrawal-row] td[data-column="number"] {
                display: none;
            }

            .withdrawal-table tbody tr[data-withdrawal-row] td[data-column="amount"] {
                text-align: left;
            }

            .withdrawal-table tbody tr[data-withdrawal-row] td[data-column="status"] {
                grid-column: 1 / -1;
                align-items: flex-start;
                border-top: 1px solid #edf1eb;
            }

            .withdrawal-table tbody tr[data-withdrawal-empty] {
                display: block;
                padding: 0;
                border: 0;
            }

            .withdrawal-table tbody tr[data-withdrawal-empty] td {
                display: block;
                min-height: 100px;
                text-align: center;
            }
        }

        @media (max-width: 640px) {
            .withdrawal-card {
                padding: 18px 14px;
                border-radius: 24px;
            }

            .withdrawal-actions .withdrawal-button {
                flex: 1 1 140px;
            }

            .withdrawal-dialog {
                padding: 20px;
            }

            .withdrawal-dialog__actions {
                flex-direction: column-reverse;
            }

            .withdrawal-dialog__actions .withdrawal-button {
                width: 100%;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .withdrawal-card,
            .withdrawal-button {
                transition: none;
            }
        }
    </style>
@endonce

<div class="withdrawal-grid">
    <section class="withdrawal-card" data-reveal aria-labelledby="withdrawal-form-title">
        <h2 class="withdrawal-card__title" id="withdrawal-form-title">Ajukan tarik simpanan</h2>
        <p class="withdrawal-card__description">Pilih sumber saldo dan isi jumlah penarikan.</p>

        @if (session('status'))
            <p class="withdrawal-notice" role="status">{{ session('status') }}</p>
        @endif

        <form
            class="withdrawal-form"
            method="POST"
            action="{{ route('anggota.simpanan.withdrawal.store') }}"
            novalidate
            data-savings-withdrawal-form
        >
            @csrf
            <input type="hidden" name="form_token" value="{{ $withdrawalToken }}">
            @php($sources = \App\Models\PengajuanTarikSimpanan::SOURCES)
            @php($preferredSource = old('sumber_saldo', session('withdrawal_source', 'sukarela')))
            <x-anggota.form-field
                id="withdrawal-source"
                name="sumber_saldo"
                label="Sumber saldo"
                type="select"
                :options="collect($sources)->map(fn ($label, $value) => ['label' => $label, 'value' => $value])->values()->all()"
                :value="is_string($preferredSource) && isset($sources[$preferredSource]) ? $preferredSource : 'sukarela'"
                :error="$errors->first('sumber_saldo') ?: null"
                data-withdrawal-source
            />
            @fragment('withdrawal-balance')
                <div data-member-region="withdrawal-balance" aria-live="polite">
                    @foreach ($withdrawalBalances as $source => $balance)
                        <div class="withdrawal-balance" data-balance-source="{{ $source }}" data-available-balance="{{ $balance }}">
                            <p class="withdrawal-balance__label">SALDO {{ strtoupper($sources[$source]) }} TERSEDIA</p>
                            <strong class="withdrawal-balance__amount">Rp {{ number_format($balance, 0, ',', '.') }}</strong>
                        </div>
                    @endforeach
                </div>
            @endfragment
            <x-anggota.form-field
                id="withdrawal-amount"
                name="jumlah"
                label="Jumlah penarikan"
                placeholder="Masukkan jumlah"
                :value="is_scalar(old('jumlah')) ? old('jumlah') : ''"
                inputmode="numeric"
                prefix="Rp"
                help="Maksimal sebesar saldo tersedia."
                :error="$errors->has('jumlah') ? $errors->first('jumlah') : null"
                :dynamic-error="true"
                required
                data-withdrawal-amount
            />
            <button type="button" class="withdrawal-fill" data-withdrawal-fill>Tarik semua</button>

            <div class="withdrawal-actions">
                <x-anggota.primary-button type="submit" class="withdrawal-button" data-withdrawal-submit>
                    <span data-withdrawal-submit-label>Ajukan tarik</span>
                </x-anggota.primary-button>
                <button type="button" class="withdrawal-button withdrawal-button--secondary" data-withdrawal-reset>Batal</button>
            </div>

            <dialog class="withdrawal-dialog" data-withdrawal-dialog aria-labelledby="withdrawal-dialog-title">
                <h3 id="withdrawal-dialog-title">Periksa pengajuan</h3>
                <p>Ajukan tarik sebesar <strong data-withdrawal-confirm-amount>Rp 0</strong> dari saldo <strong data-withdrawal-confirm-source></strong>?</p>
                <div class="withdrawal-dialog__actions">
                    <button type="button" class="withdrawal-button withdrawal-button--secondary" data-withdrawal-close>Periksa lagi</button>
                    <button type="button" class="withdrawal-button" data-withdrawal-confirm>Ajukan tarik</button>
                </div>
            </dialog>
        </form>
    </section>

    @fragment('withdrawal-history')
    <section class="withdrawal-card" data-member-region="withdrawal-history" data-reveal aria-labelledby="withdrawal-history-title">
        <h2 class="withdrawal-card__title" id="withdrawal-history-title">Riwayat pengajuan tarik</h2>
        <x-anggota.server-table-controls table-id="withdrawals-table" :paginator="$paginator" position="top" />
        <div class="withdrawal-table-wrap">
            <table class="withdrawal-table">
                <caption class="member-sr-only">Riwayat pengajuan tarik simpanan</caption>
                <thead>
                    <tr>
                        <th class="withdrawal-table__number" scope="col">No.</th>
                        <th class="withdrawal-table__date" scope="col">Tanggal</th>
                        <th scope="col">Sumber saldo</th>
                        <th class="withdrawal-table__amount" scope="col">Jumlah</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr data-withdrawal-row>
                            <td class="withdrawal-table__number" data-column="number" data-label="No.">{{ $row['number'] }}</td>
                            <td class="withdrawal-table__date" data-column="date" data-label="Tanggal pengajuan">
                                {{ \Illuminate\Support\Carbon::parse($row['tanggal_pengajuan'])->locale('id')->translatedFormat('j F Y') }}
                            </td>
                            <td data-column="source" data-label="Sumber saldo">{{ $row['sumber_saldo'] }}</td>
                            <td class="withdrawal-table__amount" data-column="amount" data-label="Jumlah">
                                <span>Rp {{ number_format($row['nominal'], 0, ',', '.') }}</span>
                            </td>
                            <td data-column="status" data-label="Status">
                                <x-anggota.badge @class([
                                    'withdrawal-status',
                                    'withdrawal-status--pending' => $row['status'] === 'menunggu',
                                    'withdrawal-status--approved' => $row['status'] === 'disetujui',
                                    'withdrawal-status--rejected' => $row['status'] === 'ditolak',
                                ])>{{ ucfirst($row['status']) }}</x-anggota.badge>
                                @if ($row['status'] === 'ditolak' && $row['catatan_admin'])
                                    <small>Alasan: {{ $row['catatan_admin'] }}</small>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr data-withdrawal-empty>
                            <td class="withdrawal-empty" colspan="5">
                                <strong>Belum ada pengajuan tarik.</strong>
                                <span>Ajukan penarikan untuk melihat riwayatnya di sini.</span>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-anggota.server-table-controls table-id="withdrawals-table" :paginator="$paginator" position="bottom" />
    </section>
    @endfragment
</div>
