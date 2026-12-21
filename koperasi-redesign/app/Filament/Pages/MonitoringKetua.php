<?php

namespace App\Filament\Pages;

use App\Models\Anggota;
use App\Models\PengajuanTarikSimpanan;
use App\Models\Pengurus;
use App\Models\Pinjaman;
use App\Models\PinjamanJenis;
use App\Models\ShuPeriode;
use App\Models\SimpananTransaksi;
use Filament\Pages\Page;
use Illuminate\Contracts\View\View;

class MonitoringKetua extends Page
{
    protected static ?string $title = 'Monitoring Koperasi';

    protected string $view = 'filament.pages.monitoring-ketua';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->role === 'ketua_primkop' && $user->isLoanOfficer();
    }

    public function getHeader(): ?View
    {
        return view('filament.admin.payroll-page-header', ['title' => 'Monitoring', 'accent' => 'Koperasi']);
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);

        $savings = SimpananTransaksi::query()
            ->whereIn('jenis', SimpananTransaksi::JENIS)
            ->select('jenis')
            ->selectRaw("SUM(CASE WHEN tipe = 'setor' THEN CAST(nominal AS SIGNED) ELSE -CAST(nominal AS SIGNED) END) AS saldo")
            ->groupBy('jenis')->pluck('saldo', 'jenis');
        $savings[SimpananTransaksi::SUKARELA_NABUNG] = SimpananTransaksi::activeNabungDeposits()->sum('nominal');

        $withdrawals = PengajuanTarikSimpanan::query()->select('status')
            ->selectRaw('COUNT(*) AS jumlah, SUM(nominal) AS nominal_pengajuan')
            ->groupBy('status')->get()->keyBy('status');

        $loans = Pinjaman::query()->select(['pinjaman_jenis_id', 'status'])
            ->selectRaw('COUNT(*) AS jumlah')
            ->groupBy(['pinjaman_jenis_id', 'status'])->get()
            ->groupBy('pinjaman_jenis_id')->map(fn ($rows) => $rows->pluck('jumlah', 'status'));

        $members = Anggota::query()->select('status')
            ->selectRaw('COUNT(*) AS jumlah')->groupBy('status')->pluck('jumlah', 'status');

        return [
            'savings' => $savings,
            'withdrawals' => $withdrawals,
            'loanCounts' => $loans,
            'loanUnits' => PinjamanJenis::query()->orderBy('id')->get(['id', 'nama']),
            'shuPeriods' => ShuPeriode::query()->orderByDesc('tahun')->get(['tahun', 'status', 'shu_bersih']),
            'members' => $members,
            'officers' => Pengurus::query()->where('aktif', true)->with('atasan:id,nama')
                ->orderByDesc('periode')->orderBy('urutan')->orderBy('id')
                ->get(['id', 'nama', 'jabatan', 'periode', 'atasan_id']),
        ];
    }
}
