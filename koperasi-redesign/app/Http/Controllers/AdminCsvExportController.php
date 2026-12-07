<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Models\Pesanan;
use App\Models\ShuPeriode;
use App\Models\SimpananTransaksi;
use App\ShuCsvImporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminCsvExportController
{
    public function members(Request $request): StreamedResponse
    {
        $this->authorizeAdmin();
        $filters = $request->validate([
            'status' => ['nullable', 'in:aktif,keluar,pensiun,pindah'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->download('anggota', function ($stream) use ($filters): void {
            fputcsv($stream, ['nip', 'nama', 'nomor_anggota', 'pangkat_golongan', 'jabatan', 'tanggal_masuk', 'tanggal_keluar', 'status'], ',', '"', '');

            Anggota::query()->with('user')
                ->whereHas('user', fn (Builder $query) => $query->where('role', 'anggota'))
                ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
                ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(function (Builder $query) use ($search): void {
                    $query->where('nama', 'like', '%'.$search.'%')
                        ->orWhere('nomor_anggota', 'like', '%'.$search.'%')
                        ->orWhereHas('user', fn (Builder $user) => $user->where('nip', 'like', '%'.$search.'%'));
                }))
                ->chunkById(500, function ($members) use ($stream): void {
                    foreach ($members as $member) {
                        fputcsv($stream, [
                            $member->user->nip,
                            $member->nama,
                            $member->nomor_anggota,
                            $member->pangkat_golongan,
                            $member->jabatan,
                            $member->tanggal_masuk?->format('Y-m-d'),
                            $member->tanggal_keluar?->format('Y-m-d'),
                            $member->status,
                        ], ',', '"', '');
                    }
                });
        });
    }

    public function savings(Request $request): StreamedResponse
    {
        $this->authorizeAdmin();
        $filters = $request->validate([
            'tahun' => ['nullable', 'integer', 'min:1900', 'max:9998'],
            'jenis' => ['nullable', 'in:pokok,wajib,sukarela,khusus'],
            'anggota_id' => ['nullable', 'integer', 'exists:anggotas,id'],
            'tipe' => ['nullable', 'in:setor,tarik'],
        ]);

        return $this->download('transaksi-simpanan', function ($stream) use ($filters): void {
            fputcsv($stream, ['nip', 'nama', 'jenis', 'tipe', 'jumlah', 'tanggal', 'keterangan'], ',', '"', '');

            SimpananTransaksi::query()->with(['anggota.user'])
                ->whereHas('anggota.user', fn (Builder $query) => $query->where('role', 'anggota'))
                ->when($filters['tahun'] ?? null, fn (Builder $query, int $year) => $query->whereYear('tanggal', $year))
                ->when($filters['jenis'] ?? null, fn (Builder $query, string $jenis) => $query->where('jenis', $jenis))
                ->when($filters['anggota_id'] ?? null, fn (Builder $query, int $memberId) => $query->where('anggota_id', $memberId))
                ->when($filters['tipe'] ?? null, fn (Builder $query, string $tipe) => $query->where('tipe', $tipe))
                ->chunkById(500, function ($transactions) use ($stream): void {
                    foreach ($transactions as $transaction) {
                        fputcsv($stream, [
                            $transaction->anggota->user->nip,
                            $transaction->anggota->nama,
                            $transaction->jenis,
                            $transaction->koreksi_dari_id === null ? $transaction->tipe : 'koreksi',
                            $transaction->nominal,
                            $transaction->tanggal->format('Y-m-d'),
                            $transaction->keterangan,
                        ], ',', '"', '');
                    }
                });
        });
    }

    public function shu(Request $request): StreamedResponse
    {
        $this->authorizeAdmin();
        $filters = $request->validate([
            'shu_tahun' => ['nullable', 'integer', 'min:1900', 'max:9998'],
            'shu_anggota' => ['nullable', 'integer', 'exists:anggotas,id'],
        ]);

        return $this->download('shu-per-anggota', function ($stream) use ($filters): void {
            fputcsv($stream, ShuCsvImporter::HEADERS, ',', '"', '');

            ShuPeriode::query()
                ->whereHas('shuAnggotas', fn (Builder $query) => $query->when($filters['shu_anggota'] ?? null, fn (Builder $allocations, int $memberId) => $allocations->where('anggota_id', $memberId)))
                ->when($filters['shu_tahun'] ?? null, fn (Builder $query, int $year) => $query->where('tahun', $year))
                ->orderBy('id')
                ->chunkById(50, function ($periods) use ($stream, $filters): void {
                    foreach ($periods as $period) {
                        $report = $period->parameter['report'] ?? [];
                        $memberRows = DB::table('shu_anggotas as allocations')
                            ->join('anggotas as members', 'members.id', '=', 'allocations.anggota_id')
                            ->join('users', 'users.id', '=', 'members.user_id')
                            ->where('allocations.shu_periode_id', $period->id)
                            ->when($filters['shu_anggota'] ?? null, fn ($query, int $memberId) => $query->where('allocations.anggota_id', $memberId))
                            ->select('allocations.anggota_id', 'members.nama', 'users.nip')
                            ->selectRaw('SUM(allocations.shu) AS total_shu')
                            ->groupBy('allocations.anggota_id', 'members.nama', 'users.nip')
                            ->orderBy('members.nama')
                            ->cursor();

                        foreach ($memberRows as $memberRow) {
                            $memberId = $memberRow->anggota_id;
                            $values = $report['import_rows'][$memberId] ?? null;
                            if (! is_array($values)) {
                                $values = $this->legacyShuValues($period, (int) $memberId, (int) $memberRow->total_shu, $report);
                            }
                            $row = ['nip' => $memberRow->nip, 'tahun' => $period->tahun] + $values;
                            fputcsv($stream, array_map(fn (string $header) => $row[$header] ?? '', ShuCsvImporter::HEADERS), ',', '"', '');
                        }
                    }
                });
        });
    }

    public function orders(Request $request): StreamedResponse
    {
        $this->authorizeAdmin();
        $filters = $request->validate([
            'status' => ['nullable', 'in:baru,diproses,siap,selesai,batal'],
        ]);

        return $this->download('pesanan', function ($stream) use ($filters): void {
            fputcsv($stream, ['nomor', 'anggota', 'tanggal', 'item', 'status'], ',', '"', '');

            Pesanan::query()->with(['anggota', 'items'])
                ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
                ->chunkById(250, function ($orders) use ($stream): void {
                    foreach ($orders as $order) {
                        $items = $order->items
                            ->map(fn ($item): string => $item->nama.' x '.$item->qty)
                            ->implode('; ');
                        fputcsv($stream, [
                            $order->kode,
                            $order->anggota?->nama,
                            $order->tanggal?->format('Y-m-d H:i:s'),
                            $items,
                            $order->status,
                        ], ',', '"', '');
                    }
                });
        });
    }

    private function legacyShuValues(ShuPeriode $period, int $memberId, int $total, array $report): array
    {
        $allocations = DB::table('shu_anggotas')->where('shu_periode_id', $period->id)->where('anggota_id', $memberId)->get()->keyBy('kode_komponen');
        $balances = $report['savings_breakdown'][$memberId] ?? [];
        foreach (['pokok', 'wajib'] as $type) {
            if (! array_key_exists($type, $balances)) {
                $balances[$type] = (int) DB::table('simpanan_transaksis')->where('anggota_id', $memberId)->where('jenis', $type)->where('tanggal', '<=', $period->tahun.'-12-31')
                    ->selectRaw("COALESCE(SUM(CASE WHEN tipe = 'setor' THEN CAST(nominal AS SIGNED) ELSE -CAST(nominal AS SIGNED) END), 0) AS saldo")->value('saldo');
            }
        }
        $value = fn (string $code, string $field): int => (int) ($allocations->get($code)?->$field ?? 0);

        return [
            'simpanan_pokok' => (int) $balances['pokok'],
            'simpanan_wajib' => (int) $balances['wajib'],
            'shu_simpanan_wajib' => $value('simpanan_pokok_wajib', 'shu'),
            'simpanan_sukarela' => $value('simpanan_sukarela', 'jumlah_dasar'),
            'shu_simpanan_sukarela' => $value('simpanan_sukarela', 'shu'),
            'jumlah_belanja' => $value('belanja', 'jumlah_dasar'),
            'shu_belanja' => $value('belanja', 'shu'),
            'jasa_sipa_angg' => $value('jasa_usipa_anggota', 'jumlah_dasar'),
            'shu_jasa_sipa_angg' => $value('jasa_usipa_anggota', 'shu'),
            'jasa_sipa_sus' => $value('jasa_usipa_khusus', 'jumlah_dasar'),
            'shu_jasa_sipa_sus' => $value('jasa_usipa_khusus', 'shu'),
            'shu_jasa_umum' => $value('jasa_umum', 'shu'),
            'total_shu' => $total,
        ];
    }

    private function download(string $prefix, callable $write): StreamedResponse
    {
        return response()->streamDownload(function () use ($write): void {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            $write($stream);
            fclose($stream);
        }, $prefix.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
    }
}
