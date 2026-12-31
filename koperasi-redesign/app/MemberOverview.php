<?php

namespace App;

use App\Models\Anggota;
use App\Models\Angsuran;
use App\Models\Dokumen;
use App\Models\Pinjaman;
use App\Models\ShuPeriode;
use App\Models\SimpananTransaksi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\File\File;

class MemberOverview
{
    public function __construct(private PublicImageUrl $images) {}

    public function annualSpending(Anggota $anggota, int $year): int
    {
        return (int) $anggota->pesanans()->where('status', 'selesai')->whereYear('selesai_pada', $year)->sum('total');
    }

    /** @return array{summary: array<string, int>, total: int} */
    public function savings(Anggota $anggota): array
    {
        $balances = $anggota->simpananTransaksis()->whereIn('jenis', SimpananTransaksi::JENIS)
            ->select('jenis')
            ->selectRaw("SUM(CASE WHEN tipe = 'setor' THEN CAST(nominal AS SIGNED) ELSE -CAST(nominal AS SIGNED) END) AS saldo")
            ->groupBy('jenis')->pluck('saldo', 'jenis');
        $summary = [];
        foreach (SimpananTransaksi::JENIS as $jenis) {
            $summary[$jenis] = (int) ($balances[$jenis] ?? 0);
        }

        return ['summary' => $summary, 'total' => array_sum($summary)];
    }

    /** @return array{name: string, nip: string, membership_number: string, jabatan: string, avatar_url: ?string, initials: string} */
    public function memberProfile(Anggota $anggota): array
    {
        $anggota->loadMissing('user');
        $name = $anggota->nama;
        $path = $anggota->avatar_path;
        $bundled = config('member-avatar.bundled')[$anggota->nomor_anggota] ?? null;
        $avatarUrl = null;
        if (filled($path) && Storage::disk('public')->fileExists($path)) {
            $avatarUrl = url()->query(Storage::disk('public')->url($path), [
                'v' => $anggota->updated_at?->getTimestamp() ?? 0,
            ]);
        } elseif ($bundled !== null && ($path === null || $path === 'avatars/'.basename($bundled)) && $this->images->exists($bundled)) {
            $avatarUrl = $this->images->resolve($bundled);
        }

        return [
            'name' => $name, 'nip' => $anggota->user->nip,
            'membership_number' => $anggota->membershipNumber(),
            'jabatan' => $anggota->jabatan ?: 'Belum diisi',
            'avatar_url' => $avatarUrl,
            'initials' => collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode(''),
        ];
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function savingsHistory(Anggota $anggota, string $jenis, ?string $tipe = null, ?int $tahun = null, int $perPage = 10): LengthAwarePaginator
    {
        // Calculate balances before year/type filters, so opening balances never reset on a filtered page.
        $ledger = $anggota->simpananTransaksis()
            ->when($jenis === SimpananTransaksi::SUKARELA_NABUNG, fn (Builder $query) => $query->activeNabungTransactions())
            ->select('simpanan_transaksis.*')
            ->selectRaw("SUM(CASE WHEN tipe = 'setor' THEN CAST(nominal AS SIGNED) ELSE -CAST(nominal AS SIGNED) END) OVER (PARTITION BY jenis ORDER BY tanggal, id ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW) AS running_balance");
        $paginator = DB::query()->fromSub($ledger, 'ledger')->where('jenis', $jenis)
            ->when($tipe !== null, fn ($query) => $query->where('tipe', $tipe))
            ->when($tahun !== null, fn ($query) => $query->whereYear('tanggal', $tahun))
            ->orderByDesc('tanggal')->orderByDesc('id')->paginate($perPage)->withQueryString();
        $first = $paginator->firstItem() ?? 0;

        return $paginator->through(function ($row, int $index) use ($first): array {
            $date = Carbon::parse($row->tanggal)->locale('id');

            return [
                'id' => (int) $row->id, 'number' => $first + $index, 'jenis' => $row->jenis, 'type' => $row->tipe,
                'year' => $date->year, 'month' => $date->translatedFormat('F'), 'date' => $date->toDateString(),
                'nominal' => (int) $row->nominal, 'amount' => $row->tipe === 'tarik' ? -(int) $row->nominal : (int) $row->nominal,
                'running_balance' => (int) $row->running_balance,
            ];
        });
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function savingsYears(Anggota $anggota, string $jenis, ?string $tipe = null, ?int $tahun = null, int $perPage = 10): LengthAwarePaginator
    {
        $yearExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%Y', tanggal) AS INTEGER)" : 'YEAR(tanggal)';
        $paginator = $anggota->simpananTransaksis()
            ->when($jenis === SimpananTransaksi::SUKARELA_NABUNG, fn (Builder $query) => $query->activeNabungTransactions(), fn (Builder $query) => $query->where('jenis', $jenis))
            ->when($tipe !== null, fn ($query) => $query->where('tipe', $tipe))
            ->when($tahun !== null, fn ($query) => $query->whereYear('tanggal', $tahun))
            ->selectRaw($yearExpression.' AS year')
            ->selectRaw("SUM(CASE WHEN tipe = 'setor' THEN CAST(nominal AS SIGNED) ELSE -CAST(nominal AS SIGNED) END) AS amount")
            ->selectRaw('MAX(tanggal) AS latest_date')->groupByRaw($yearExpression)
            ->orderByDesc('latest_date')->orderByDesc('year')->paginate($perPage)->withQueryString();
        $anggota->loadMissing('user');
        $nip = $anggota->membershipNumber();
        $first = $paginator->firstItem() ?? 0;

        return $paginator->through(fn ($row, int $index): array => [
            'number' => $first + $index, 'year' => (int) $row->year, 'amount' => (int) $row->amount, 'nip' => $nip,
        ]);
    }

    /** @return Builder<Pinjaman> */
    private function loanQuery(Anggota $anggota): Builder
    {
        return Pinjaman::query()->where('anggota_id', $anggota->id)->with('jenis')
            ->withSum(['angsurans as paid_principal' => fn (Builder $query) => $query->where('status', 'lunas')], 'pokok')
            ->withSum(['angsurans as paid_total' => fn (Builder $query) => $query->where('status', 'lunas')], 'total')
            ->withCount(['angsurans as unpaid_count' => fn (Builder $query) => $query->where('status', '!=', 'lunas')])
            ->withCount(['angsurans as overdue_count' => fn (Builder $query) => $query->where('status', '!=', 'lunas')->where('jatuh_tempo', '<', today(config('filament.admin_timezone'))->toDateString())]);
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function loanList(Anggota $anggota, ?string $status = null, ?string $jenis = null, int $perPage = 10): LengthAwarePaginator
    {
        $paginator = $this->loanQuery($anggota)
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($jenis !== null, fn (Builder $query) => $query->whereHas('jenis', fn (Builder $kind) => $kind->where('kode', $jenis)))
            ->orderByDesc('tanggal_pengajuan')->orderByDesc('id')->paginate($perPage)->withQueryString();
        $first = $paginator->firstItem() ?? 0;

        return $paginator->through(fn (Pinjaman $loan, int $index): array => array_merge($this->loanRow($loan), ['number' => $first + $index]));
    }

    /** @return array<string, mixed> */
    private function loanRow(Pinjaman $loan): array
    {
        return [
            'id' => $loan->id, 'application_number' => $loan->kode,
            'loan_type' => $loan->jenis->unitLabel(),
            'total' => $loan->jumlah, 'term' => $loan->tenor_bulan,
            'interest_rate' => $loan->bunga_persen_per_bulan,
            'payment_method' => $loan->metode_bayar === 'potong_gaji' ? 'Potong Gaji' : 'Tunjangan Kinerja',
            'remaining' => max(0, $loan->jumlah - (int) $loan->paid_principal),
            'paid_total' => (int) $loan->paid_total, 'remaining_installments' => (int) $loan->unpaid_count,
            'overdue_count' => (int) $loan->overdue_count, 'status' => LoanWorkflow::label($loan),
            'date' => $loan->tanggal_pengajuan->toDateString(),
            'disbursed_date' => $loan->tanggal_pencairan?->locale('id')->translatedFormat('j F Y'),
            'approved_date' => $loan->tanggal_disetujui?->locale('id')->translatedFormat('j F Y') ?? '-',
            'needs_akad' => $loan->jenis->requiresAkadDocument(),
            'rejection_reason' => $loan->status === 'ditolak' ? ($loan->rejection_reason ?? $loan->catatan_admin) : null,
            'action_url' => route('anggota.pinjaman.detail', ['id' => $loan->id]),
            'action_aria_label' => 'Lihat detail pengajuan '.$loan->kode,
        ];
    }

    /** @return array<string, mixed> */
    public function loanDetail(Anggota $anggota, int $id): array
    {
        $loan = $this->loanQuery($anggota)->with(['angsurans' => fn (HasMany $query) => $query->orderBy('angsuran_ke')->orderBy('id')])->findOrFail($id);
        $result = $this->loanRow($loan);
        $result['monthly_installment'] = app(LoanSimulator::class)->monthlySummary($loan);
        $result['schedule'] = $loan->angsurans->map(fn (Angsuran $installment): array => [
            'number' => $installment->angsuran_ke,
            'period' => $installment->jatuh_tempo->locale('id')->translatedFormat('F Y'),
            'principal' => $installment->pokok, 'interest' => $installment->bunga, 'total' => $installment->total,
            'status' => $installment->statusLabel(),
            'payment_type' => AdminLoans::PAYMENT_TYPES[$installment->jenis_pembayaran] ?? '-',
            'paid_date' => $installment->tanggal_bayar?->locale('id')->translatedFormat('j F Y') ?? '-',
        ])->all();
        $result['akad_available'] = $loan->dokumen_akad_path !== null && Storage::disk('local')->exists($loan->dokumen_akad_path);

        return $result;
    }

    /** @return array{active_remaining: int, disbursed_total: int, pending_total: int} */
    public function loanSummary(Anggota $anggota): array
    {
        $loans = $anggota->pinjamans()->select(['id', 'status', 'jumlah'])
            ->withSum(['angsurans as paid_principal' => fn (Builder $query) => $query->where('status', 'lunas')], 'pokok')->get();

        return [
            'active_remaining' => (int) $loans->where('status', 'berjalan')->sum(fn (Pinjaman $loan): int => max(0, $loan->jumlah - (int) $loan->paid_principal)),
            // There is no disbursement ledger/date yet. These statuses indicate disbursed loans.
            'disbursed_total' => (int) $loans->whereIn('status', ['berjalan', 'lunas'])->sum('jumlah'),
            'pending_total' => (int) $loans->whereIn('status', ['diajukan', Pinjaman::PENDING_REJECTION])->sum('jumlah'),
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    public function activeLoans(Anggota $anggota): Collection
    {
        return $anggota->pinjamans()->where('status', 'berjalan')
            ->withSum(['angsurans as paid_principal' => fn (Builder $query) => $query->where('status', 'lunas')], 'pokok')
            ->with([
                'jenis',
                'angsurans' => fn (HasMany $query) => $query->whereIn('status', ['belum', 'tunggak'])
                    ->orderBy('jatuh_tempo')->orderBy('angsuran_ke'),
            ])->orderBy('tanggal_pengajuan')->orderBy('id')->get()
            ->map(function (Pinjaman $loan): array {
                $next = $loan->angsurans->first();

                return [
                    'id' => $loan->id, 'code' => $loan->kode, 'type' => $loan->jenis->kode,
                    'type_name' => $loan->jenis->unitLabel(), 'amount' => $loan->jumlah,
                    'remaining_principal' => max(0, $loan->jumlah - (int) $loan->paid_principal),
                    'next_installment' => $next === null ? null : [
                        'number' => $next->angsuran_ke, 'due_date' => $next->jatuh_tempo->toDateString(), 'amount' => $next->total,
                    ],
                    'overdue_count' => $loan->angsurans->filter(fn (Angsuran $installment): bool => $installment->isOverdue())->count(),
                ];
            });
    }

    /** @return array{year: int, amount: int}|null */
    public function latestShu(Anggota $anggota): ?array
    {
        $periode = ShuPeriode::where('status', 'ditetapkan')->orderByDesc('tahun')->first();
        if ($periode === null) {
            return null;
        }
        $allocation = $anggota->shuAnggotas()->where('shu_periode_id', $periode->id)
            ->selectRaw('COUNT(*) AS allocation_count, COALESCE(SUM(shu), 0) AS total_shu')->first();
        if ((int) $allocation->allocation_count === 0) {
            return null;
        }

        return ['year' => $periode->tahun, 'amount' => (int) $allocation->total_shu];
    }

    /** @return Collection<int, array{year: int, amount: int}> */
    public function shuHistory(Anggota $anggota): Collection
    {
        return $anggota->shuAnggotas()->join('shu_periodes', 'shu_periodes.id', '=', 'shu_anggotas.shu_periode_id')
            ->where('shu_periodes.status', 'ditetapkan')->select('shu_periodes.tahun')
            ->selectRaw('SUM(shu_anggotas.shu) AS total_shu')->groupBy('shu_periodes.tahun')
            ->orderByDesc('shu_periodes.tahun')->get()
            ->map(fn ($row): array => ['year' => (int) $row->tahun, 'amount' => (int) $row->total_shu]);
    }

    /** @return array{rows: array<int, array<string, mixed>>, total: int} */
    public function shuDetail(Anggota $anggota, int $year): array
    {
        $period = ShuPeriode::where('tahun', $year)->where('status', 'ditetapkan')->firstOrFail();
        $allocations = $anggota->shuAnggotas()->where('shu_anggotas.shu_periode_id', $period->id)
            ->join('shu_komponens', 'shu_komponens.id', '=', 'shu_anggotas.shu_komponen_id')
            ->select('shu_komponens.kode')->selectRaw('SUM(jumlah_dasar) AS base, SUM(shu) AS amount')
            ->groupBy('shu_komponens.kode')->get()->keyBy('kode');
        abort_if($allocations->isEmpty(), 404);
        $balances = $period->parameter['report']['savings_breakdown'][$anggota->id] ?? $anggota->simpananTransaksis()->whereIn('jenis', ['pokok', 'wajib'])->where('tanggal', '<=', $year.'-12-31')
            ->select('jenis')->selectRaw("SUM(CASE WHEN tipe = 'setor' THEN CAST(nominal AS SIGNED) ELSE -CAST(nominal AS SIGNED) END) AS saldo")
            ->groupBy('jenis')->pluck('saldo', 'jenis');
        $rows = [
            ['type' => 'Simpanan Pokok', 'amount' => (int) ($balances['pokok'] ?? 0), 'shu' => '-'],
            ['type' => 'Simpanan Wajib', 'amount' => (int) ($balances['wajib'] ?? 0), 'shu' => (int) ($allocations->get('simpanan_pokok_wajib')?->amount ?? 0)],
        ];
        foreach (['simpanan_sukarela' => 'Simpanan Sukarela', 'belanja' => 'Jumlah Belanja', 'jasa_usipa_anggota' => 'Jasa Sipa Angg', 'jasa_usipa_khusus' => 'Jasa Sipa Sus', 'jasa_umum' => 'Jasa Umum'] as $code => $label) {
            $rows[] = ['type' => $label, 'amount' => $code === 'jasa_umum' ? null : (int) ($allocations->get($code)?->base ?? 0), 'shu' => (int) ($allocations->get($code)?->amount ?? 0)];
        }

        return ['rows' => array_map(fn (array $row, int $index): array => array_merge(['number' => $index + 1], $row), $rows, array_keys($rows)), 'total' => (int) $allocations->sum('amount')];
    }

    /** @return Collection<int, array<string, mixed>> */
    public function recentOrders(Anggota $anggota, int $limit = 5): Collection
    {
        return $anggota->pesanans()->withCount('items')->orderByDesc('tanggal')->orderByDesc('id')
            ->limit(max(1, min(20, $limit)))->get()
            ->map(fn ($order): array => [
                'id' => $order->id, 'code' => $order->kode,
                'date' => $order->tanggal->locale('id')->translatedFormat('d F Y'),
                'status' => $order->status, 'total' => $order->total, 'item_count' => (int) $order->items_count,
            ]);
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function orderList(Anggota $anggota, ?string $status = null, int $perPage = 10): LengthAwarePaginator
    {
        $paginator = $anggota->pesanans()->withSum('items', 'qty')->withSum('items', 'subtotal')
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->orderByDesc('tanggal')->orderByDesc('id')->paginate($perPage)->withQueryString();
        $first = $paginator->firstItem() ?? 0;

        return $paginator->through(fn ($order, int $index): array => [
            'id' => $order->id, 'number' => $first + $index,
            'date' => $order->tanggal->locale('id')->translatedFormat('d F Y'),
            'item_count' => (int) $order->items_sum_qty, 'total' => (int) $order->items_sum_subtotal,
            'status' => $order->status === 'siap' ? 'Siap diambil' : ucfirst($order->status),
            'action_url' => route('anggota.pesanan.detail', ['id' => $order->id]),
            'action_aria_label' => 'Lihat detail order tanggal '.$order->tanggal->locale('id')->translatedFormat('d F Y'),
        ]);
    }

    /** @return array<string, mixed> */
    public function orderDetail(Anggota $anggota, int $id): array
    {
        $order = $anggota->pesanans()->with(['items' => fn (HasMany $query) => $query->with('produk')->orderBy('id')])->findOrFail($id);
        $items = $order->items->map(fn ($item): array => [
            'name' => $item->nama, 'price' => $item->harga, 'quantity' => $item->qty, 'total' => $item->subtotal,
            'image' => $this->images->resolve($item->produk?->foto),
        ])->all();

        return [
            'completed_date' => $order->selesai_pada?->locale('id')->translatedFormat('j F Y H:i'),
            'can_cancel' => $order->status === 'baru',
            'id' => $order->id, 'date' => $order->tanggal->locale('id')->translatedFormat('d F Y'),
            'status' => $order->status === 'siap' ? 'Siap diambil' : ucfirst($order->status), 'items' => $items, 'total' => (int) $order->items->sum('subtotal'),
        ];
    }

    public function privateDocumentPath(?string $path): ?string
    {
        if ($path === null || trim($path) === '' || str_contains($path, '..') || str_contains($path, ':') || str_contains($path, "\0") || str_starts_with($path, '/') || str_starts_with($path, '\\')) {
            return null;
        }

        return Storage::disk('local')->exists($path) ? $path : null;
    }

    public function isPdfDocument(?string $path): bool
    {
        $safePath = $this->privateDocumentPath($path);

        if ($safePath === null || strtolower(pathinfo($safePath, PATHINFO_EXTENSION)) !== 'pdf') {
            return false;
        }

        return (new File(Storage::disk('local')->path($safePath)))->getMimeType() === 'application/pdf';
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function publishedDocuments(int $perPage = 10): LengthAwarePaginator
    {
        $paginator = Dokumen::where('published', true)->orderByDesc('tahun')->orderByDesc('id')->paginate($perPage)->withQueryString();
        $first = $paginator->firstItem() ?? 0;

        return $paginator->through(function ($document, int $index) use ($first): array {
            $path = $this->privateDocumentPath($document->file_path);
            $actions = [];

            if ($path !== null) {
                if ($this->isPdfDocument($path)) {
                    $actions[] = [
                        'url' => route('anggota.dokumen.view', ['id' => $document->id]),
                        'label' => 'Lihat',
                        'aria_label' => 'Lihat dokumen '.$document->judul,
                        'target' => '_blank',
                        'rel' => 'noopener',
                    ];
                }

                $actions[] = [
                    'url' => route('anggota.dokumen.download', ['id' => $document->id]),
                    'label' => 'Unduh',
                    'aria_label' => 'Unduh dokumen '.$document->judul,
                ];
            }

            return [
                'id' => $document->id, 'number' => $first + $index, 'title' => $document->judul, 'year' => $document->tahun,
                'action_links' => $actions,
                'action_url' => $path !== null ? route('anggota.dokumen.download', ['id' => $document->id]) : null,
                'action_aria_label' => 'Unduh dokumen '.$document->judul, 'action_text' => 'Dokumen belum tersedia',
            ];
        });
    }

    /** @return array<string, mixed> */
    public function dashboard(Anggota $anggota): array
    {
        $anggota->loadMissing('user');
        $savings = $this->savings($anggota);
        $summary = $savings['summary'];
        $totalSimpanan = $savings['total'];
        $loanSummary = $this->loanSummary($anggota);
        $composition = [];
        foreach (['pokok' => '#4a9cc4', 'wajib' => '#2fa37a', 'sukarela' => '#7fad39', 'khusus' => '#f0c23b'] as $jenis => $color) {
            $composition[] = [
                'name' => ucfirst($jenis), 'amount' => $summary[$jenis],
                'percent' => $totalSimpanan > 0 ? round($summary[$jenis] / $totalSimpanan * 100, 1) : 0.0,
                'color' => $color,
            ];
        }
        $compositionLabel = 'Komposisi simpanan: '.collect($composition)
            ->map(fn (array $segment): string => strtolower($segment['name']).' '.number_format($segment['percent'], 1, ',', '.').' persen')->implode(', ').'.';
        $stats = [
            'simpanan' => collect($composition)->map(fn (array $segment): array => ['name' => 'Simpanan '.$segment['name'], 'amount' => $segment['amount']])->all(),
            'pinjaman' => [
                ['name' => 'Pinjaman Aktif', 'amount' => $loanSummary['active_remaining']],
                ['name' => 'Total Pinjaman Cair', 'amount' => $loanSummary['disbursed_total']],
                ['name' => 'Pinjaman Dalam Pengajuan', 'amount' => $loanSummary['pending_total']],
            ],
        ];

        return compact('summary', 'totalSimpanan', 'composition', 'compositionLabel', 'stats');
    }
}
