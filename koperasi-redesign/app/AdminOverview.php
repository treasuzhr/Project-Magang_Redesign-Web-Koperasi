<?php

namespace App;

use App\Filament\Resources\PengajuanTariks\PengajuanTarikResource;
use App\Filament\Resources\Pesanans\PesananResource;
use App\Filament\Resources\Pinjamans\PinjamanResource;
use App\Models\Anggota;
use App\Models\PengajuanTarikSimpanan;
use App\Models\Pesanan;
use App\Models\Pinjaman;
use App\Models\SimpananTransaksi;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AdminOverview
{
    /** @return array{active_members: int, savings: int, running_loans: int, pending_loans: int, new_orders: int} */
    public function totals(): array
    {
        return [
            'active_members' => Anggota::where('status', 'aktif')->count(),
            'savings' => (int) SimpananTransaksi::query()->where('jenis', '!=', SimpananTransaksi::SUKARELA_NABUNG)
                ->selectRaw("COALESCE(SUM(CASE WHEN tipe = 'setor' THEN CAST(nominal AS SIGNED) ELSE -CAST(nominal AS SIGNED) END), 0) AS saldo")->value('saldo'),
            'running_loans' => Pinjaman::where('status', 'berjalan')->count(),
            'pending_loans' => Pinjaman::where('status', 'diajukan')->count(),
            'new_orders' => Pesanan::where('status', 'baru')->count(),
        ];
    }

    /** @return array{loans: int, orders: int, withdrawals: int} */
    public function actionCounts(): array
    {
        return [
            'loans' => Pinjaman::query()->where('status', 'diajukan')->count(),
            'orders' => Pesanan::query()->where('status', 'baru')->count(),
            'withdrawals' => PengajuanTarikSimpanan::query()->where('status', 'menunggu')->count(),
        ];
    }

    /** @return array<int, array{primary: string, secondary: string, amount: int, url: string}> */
    public function actionItems(string $tab): array
    {
        return match ($tab) {
            'loans' => Pinjaman::query()->with('anggota:id,nama')->where('status', 'diajukan')->orderBy('tanggal_pengajuan')->orderBy('id')->limit(5)->get()
                ->map(fn (Pinjaman $loan): array => [
                    'primary' => $loan->anggota->nama,
                    'secondary' => $loan->kode.' · '.$loan->tanggal_pengajuan->locale('id')->translatedFormat('d M Y'),
                    'amount' => (int) $loan->jumlah,
                    'url' => PinjamanResource::getUrl('view', ['record' => $loan]),
                ])->all(),
            'orders' => Pesanan::query()->with('anggota:id,nama')->where('status', 'baru')->orderBy('tanggal')->orderBy('id')->limit(5)->get()
                ->map(fn (Pesanan $order): array => [
                    'primary' => $order->anggota->nama,
                    'secondary' => $order->kode.' · '.$order->tanggal->locale('id')->translatedFormat('d M Y'),
                    'amount' => (int) $order->total,
                    'url' => PesananResource::getUrl('view', ['record' => $order]),
                ])->all(),
            'withdrawals' => PengajuanTarikSimpanan::query()->with('anggota:id,nama')->where('status', 'menunggu')->orderBy('tanggal_pengajuan')->orderBy('id')->limit(5)->get()
                ->map(fn (PengajuanTarikSimpanan $withdrawal): array => [
                    'primary' => $withdrawal->anggota->nama,
                    'secondary' => $withdrawal->tanggal_pengajuan->locale('id')->translatedFormat('d M Y'),
                    'amount' => $withdrawal->nominal,
                    'url' => PengajuanTarikResource::getUrl('view', ['record' => $withdrawal]),
                ])->all(),
            default => abort(404),
        };
    }

    /** @return array<int, int> */
    public function savingsYears(bool $includeNabung = false): array
    {
        $query = DB::table('simpanan_transaksis')
            ->when(! $includeNabung, fn (Builder $query) => $query->where('jenis', '!=', SimpananTransaksi::SUKARELA_NABUNG));

        return $this->yearsFor($query, 'tanggal');
    }

    /** @return array<int, int> */
    public function orderYears(): array
    {
        return $this->yearsFor(DB::table('pesanans'), 'tanggal');
    }

    /** @return array{labels: array<int, string>, setor: array<int, int>, tarik: array<int, int>, hasData: bool} */
    public function monthlySavings(int $year): array
    {
        $monthExpression = $this->monthExpression('tanggal');
        $rows = DB::table('simpanan_transaksis')
            ->where('jenis', '!=', SimpananTransaksi::SUKARELA_NABUNG)
            ->where('tanggal', '>=', sprintf('%04d-01-01', $year))
            ->where('tanggal', '<', sprintf('%04d-01-01', $year + 1))
            ->selectRaw($monthExpression.' AS month')
            ->selectRaw("SUM(CASE WHEN tipe = 'setor' THEN nominal ELSE 0 END) AS setor, SUM(CASE WHEN tipe = 'tarik' THEN nominal ELSE 0 END) AS tarik")
            ->groupByRaw($monthExpression)
            ->get()
            ->keyBy(fn (object $row): int => (int) $row->month);
        $months = range(1, 12);

        return [
            'labels' => array_map(fn (int $month): string => CarbonImmutable::create(2020, $month, 1)->locale('id')->translatedFormat('M'), $months),
            'setor' => array_map(fn (int $month): int => (int) ($rows->get($month)?->setor ?? 0), $months),
            'tarik' => array_map(fn (int $month): int => (int) ($rows->get($month)?->tarik ?? 0), $months),
            'hasData' => $rows->isNotEmpty(),
        ];
    }

    /** @return array{labels: array<int, string>, counts: array<int, int>, hasData: bool} */
    public function monthlyOrders(int $year): array
    {
        $monthExpression = $this->monthExpression('tanggal');
        $rows = DB::table('pesanans')
            ->where('tanggal', '>=', sprintf('%04d-01-01', $year))
            ->where('tanggal', '<', sprintf('%04d-01-01', $year + 1))
            ->selectRaw($monthExpression.' AS month, COUNT(*) AS total')
            ->groupByRaw($monthExpression)
            ->get()
            ->keyBy(fn (object $row): int => (int) $row->month);
        $months = range(1, 12);

        return [
            'labels' => array_map(fn (int $month): string => CarbonImmutable::create(2020, $month, 1)->locale('id')->translatedFormat('M'), $months),
            'counts' => array_map(fn (int $month): int => (int) ($rows->get($month)?->total ?? 0), $months),
            'hasData' => $rows->isNotEmpty(),
        ];
    }

    /** @return array{labels: array<int, string>, counts: array<int, int>} */
    public function loanStatuses(): array
    {
        $counts = Pinjaman::query()->select('status')->selectRaw('COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return ['labels' => array_map(fn (string $status): string => $status === Pinjaman::PENDING_REJECTION ? 'Menunggu penolakan Kanit' : ucfirst($status), Pinjaman::STATUSES), 'counts' => array_map(fn (string $status): int => (int) ($counts[$status] ?? 0), Pinjaman::STATUSES)];
    }

    /** @return array{labels: array<int, string>, balances: array<int, int>, hasData: bool} */
    public function savingsByType(): array
    {
        $types = ['pokok' => 'Pokok', 'wajib' => 'Wajib', 'sukarela' => 'Sukarela'];
        $totals = DB::table('simpanan_transaksis')
            ->whereIn('jenis', array_keys($types))
            ->select('jenis')
            ->selectRaw("SUM(CASE WHEN tipe = 'setor' THEN CAST(nominal AS SIGNED) ELSE -CAST(nominal AS SIGNED) END) AS saldo")
            ->groupBy('jenis')
            ->pluck('saldo', 'jenis');
        $balances = array_map(fn (string $type): int => (int) ($totals[$type] ?? 0), array_keys($types));

        return [
            'labels' => array_values($types),
            'balances' => $balances,
            'hasData' => collect($balances)->contains(fn (int $balance): bool => $balance > 0),
        ];
    }

    /** @return array<int, int> */
    private function yearsFor(Builder $query, string $column): array
    {
        $yearExpression = $this->yearExpression($column);

        return $query->selectRaw($yearExpression.' AS year')
            ->groupByRaw($yearExpression)
            ->orderByDesc('year')
            ->pluck('year')
            ->map(fn (mixed $year): int => (int) $year)
            ->all();
    }

    private function monthExpression(string $column): string
    {
        return DB::getDriverName() === 'sqlite' ? "CAST(strftime('%m', $column) AS INTEGER)" : "MONTH($column)";
    }

    private function yearExpression(string $column): string
    {
        return DB::getDriverName() === 'sqlite' ? "CAST(strftime('%Y', $column) AS INTEGER)" : "YEAR($column)";
    }
}
