<?php

namespace App\Http\Controllers;

use App\Filament\Support\DateRangeFilter;
use App\LoanWorkflow;
use App\Models\Anggota;
use App\Models\Pesanan;
use App\Models\Pinjaman;
use App\Models\ShuPeriode;
use App\Models\SimpananTransaksi;
use App\ShuCsvImporter;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminXlsxExportController
{
    public function members(Request $request): StreamedResponse
    {
        $this->authorizeAdmin();
        $filters = $request->validate([
            'status' => ['nullable', 'in:aktif,keluar,pensiun,pindah'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $headers = ['nip', 'nama', 'nomor_anggota', 'pangkat_golongan', 'jabatan', 'tanggal_masuk', 'tanggal_keluar', 'status'];

        return $this->download('anggota', $headers, function (callable $append) use ($filters): void {
            Anggota::query()->with('user')
                ->whereHas('user', fn (Builder $query) => $query->where('role', 'anggota'))
                ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
                ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(function (Builder $query) use ($search): void {
                    $query->where('nama', 'like', '%'.$search.'%')
                        ->orWhere('nomor_anggota', 'like', '%'.$search.'%')
                        ->orWhereHas('user', fn (Builder $user) => $user->where('nip', 'like', '%'.$search.'%'));
                }))
                ->chunkById(500, function ($members) use ($append): void {
                    foreach ($members as $member) {
                        $append([
                            $member->user->nip,
                            $member->nama,
                            $member->nomor_anggota,
                            $member->pangkat_golongan,
                            $member->jabatan,
                            $member->tanggal_masuk,
                            $member->tanggal_keluar,
                            $member->status,
                        ]);
                    }
                });
        }, [5 => 'yyyy-mm-dd', 6 => 'yyyy-mm-dd']);
    }

    public function savings(Request $request): StreamedResponse
    {
        $this->authorizeAdmin();
        $filters = $request->validate([
            'tahun' => ['nullable', 'integer', 'min:1900', 'max:9998'],
            'jenis' => ['nullable', Rule::in(SimpananTransaksi::JENIS_LEDGER)],
            'anggota_id' => ['nullable', 'integer', 'exists:anggotas,id'],
            'tipe' => ['nullable', 'in:setor,tarik'],
        ]);

        $headers = ['nip', 'nama', 'jenis', 'tipe', 'jumlah', 'tanggal', 'keterangan'];

        return $this->download('transaksi-simpanan', $headers, function (callable $append) use ($filters): void {
            SimpananTransaksi::query()->with(['anggota.user'])
                ->whereHas('anggota.user', fn (Builder $query) => $query->where('role', 'anggota'))
                ->when($filters['tahun'] ?? null, fn (Builder $query, int $year) => $query->whereYear('tanggal', $year))
                ->when($filters['jenis'] ?? null, fn (Builder $query, string $jenis) => $query->where('jenis', $jenis))
                ->when($filters['anggota_id'] ?? null, fn (Builder $query, int $memberId) => $query->where('anggota_id', $memberId))
                ->when($filters['tipe'] ?? null, fn (Builder $query, string $tipe) => $query->where('tipe', $tipe))
                ->chunkById(500, function ($transactions) use ($append): void {
                    foreach ($transactions as $transaction) {
                        $append([
                            $transaction->anggota->user->nip,
                            $transaction->anggota->nama,
                            $transaction->jenis,
                            $transaction->koreksi_dari_id === null ? $transaction->tipe : 'koreksi',
                            $transaction->nominal,
                            $transaction->tanggal,
                            $transaction->keterangan,
                        ]);
                    }
                });
        }, [5 => 'yyyy-mm-dd']);
    }

    public function shu(Request $request): StreamedResponse
    {
        $this->authorizeAdmin();
        $filters = $request->validate([
            'shu_tahun' => ['nullable', 'integer', 'min:1900', 'max:9998'],
            'shu_anggota' => ['nullable', 'integer', 'exists:anggotas,id'],
        ]);

        return $this->download('shu-per-anggota', ShuCsvImporter::HEADERS, function (callable $append) use ($filters): void {
            ShuPeriode::query()
                ->whereHas('shuAnggotas', fn (Builder $query) => $query->when($filters['shu_anggota'] ?? null, fn (Builder $allocations, int $memberId) => $allocations->where('anggota_id', $memberId)))
                ->when($filters['shu_tahun'] ?? null, fn (Builder $query, int $year) => $query->where('tahun', $year))
                ->orderBy('id')
                ->chunkById(50, function ($periods) use ($append, $filters): void {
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
                            $append(array_map(fn (string $header) => $row[$header] ?? null, ShuCsvImporter::HEADERS));
                        }
                    }
                });
        });
    }

    public function orders(Request $request): StreamedResponse
    {
        abort_unless(auth()->user()?->role === 'admin' || auth()->user()?->isMarketAdmin(), 403);
        $filters = $request->validate([
            'status' => ['nullable', 'in:baru,diproses,siap,selesai,batal'],
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return $this->download('pesanan', ['nomor', 'anggota', 'tanggal', 'item', 'status'], function (callable $append) use ($filters): void {
            DateRangeFilter::apply(Pesanan::query(), 'tanggal', $filters, withTime: true)
                ->with(['anggota', 'items'])
                ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
                ->chunkById(250, function ($orders) use ($append): void {
                    foreach ($orders as $order) {
                        $items = $order->items
                            ->map(fn ($item): string => $item->nama.' x '.$item->qty)
                            ->implode('; ');
                        $append([
                            $order->kode,
                            $order->anggota?->nama,
                            $order->tanggal,
                            $items,
                            $order->status,
                        ]);
                    }
                });
        }, [2 => 'yyyy-mm-dd hh:mm:ss']);
    }

    public function loans(Request $request): StreamedResponse
    {
        $this->authorizeAdmin();
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(Pinjaman::STATUSES)],
            'dalam_proses' => ['nullable', 'boolean'],
            'tahap' => ['nullable', Rule::in(array_keys(LoanWorkflow::panelStatusOptions()))],
            'jenis' => ['nullable', 'integer', 'exists:pinjaman_jenis,id'],
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $headers = ['kode', 'anggota', 'jenis', 'jumlah', 'tenor_bulan', 'status', 'tanggal_pengajuan', 'tanggal_pencairan'];

        return $this->download('pinjaman', $headers, function (callable $append) use ($filters): void {
            $query = DateRangeFilter::apply(Pinjaman::query(), 'tanggal_pengajuan', $filters)
                ->with(['anggota:id,nama', 'jenis:id,kode,nama'])
                ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
                ->when($filters['dalam_proses'] ?? null, fn (Builder $query) => $query->whereIn('status', LoanWorkflow::IN_PROCESS_STATUSES))
                ->when($filters['tahap'] ?? null, fn (Builder $query, string $status) => LoanWorkflow::filterPanelStatus($query, $status))
                ->when($filters['jenis'] ?? null, fn (Builder $query, int $type) => $query->where('pinjaman_jenis_id', $type));

            $search = preg_replace('/(\s|\x{3164}|\x{1160})+/u', ' ', $filters['search'] ?? '') ?? '';
            foreach (array_filter(str_getcsv($search, separator: ' ', escape: '\\'), fn ($word): bool => filled($word)) as $word) {
                $pattern = '%'.$word.'%';
                $query->where(fn (Builder $query): Builder => $query->whereLike('kode', $pattern)
                    ->orWhereHas('anggota', fn (Builder $member): Builder => $member->whereLike('nama', $pattern))
                    ->orWhereHas('anggota.user', fn (Builder $user): Builder => $user->whereLike('nip', $pattern)));
            }

            $query->chunkByIdDesc(250, function ($loans) use ($append): void {
                foreach ($loans as $loan) {
                    $append([
                        $loan->kode,
                        $loan->anggota->nama,
                        $loan->jenis->unitLabel(),
                        $loan->jumlah,
                        $loan->tenor_bulan,
                        LoanWorkflow::panelLabel($loan),
                        $loan->tanggal_pengajuan,
                        $loan->tanggal_pencairan,
                    ]);
                }
            });
        }, [6 => 'yyyy-mm-dd', 7 => 'yyyy-mm-dd']);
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

    private function download(string $prefix, array $headers, callable $write, array $dateFormats = []): StreamedResponse
    {
        $format = request()->query('format', 'xlsx');
        abort_unless(in_array($format, ['xlsx', 'csv', 'print'], true), 404);
        $filename = $prefix.'-'.now()->format('Y-m-d');
        $formatValues = static fn (array $values): array => array_map(
            static fn (mixed $value, int $index): mixed => $value instanceof DateTimeInterface
                ? $value->format(str_contains($dateFormats[$index] ?? '', 'hh') ? 'Y-m-d H:i' : 'Y-m-d')
                : $value,
            $values,
            array_keys($values),
        );

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($headers, $write, $formatValues): void {
                $file = fopen('php://output', 'wb');
                try {
                    fwrite($file, "\xEF\xBB\xBF");
                    fputcsv($file, $headers, ',', '"', '');
                    $write(function (array $values) use ($file, $formatValues): void {
                        $values = array_map(static fn (mixed $value): mixed => is_string($value) && preg_match('/^(?:[\s\p{Cf}]*[=+@-]|[\t\r\n])/u', $value)
                            ? "'".$value
                            : $value, $formatValues($values));
                        fputcsv($file, $values, ',', '"', '');
                    });
                } finally {
                    fclose($file);
                }
            }, $filename.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        if ($format === 'print') {
            return response()->stream(function () use ($prefix, $headers, $write, $formatValues): void {
                echo view('filament.admin.export-print', [
                    'title' => $prefix === 'shu-per-anggota' ? 'SHU per Anggota' : ucfirst(str_replace('-', ' ', $prefix)),
                    'headers' => $headers,
                    'exportedOn' => now(config('filament.admin_timezone'))->locale('id')->translatedFormat('d F Y'),
                ])->render();
                $write(function (array $values) use ($formatValues): void {
                    echo '<tr>';
                    foreach ($formatValues($values) as $value) {
                        echo '<td>'.e($value).'</td>';
                    }
                    echo '</tr>';
                });
                echo '</tbody></table></div></main></body></html>';
            }, 200, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store']);
        }

        return response()->streamDownload(function () use ($headers, $write, $dateFormats): void {
            $writer = new Writer;
            $writer->openToFile('php://output');

            try {
                $writer->addRow(Row::fromValues($headers, (new Style)->setFontBold()));
                $widths = array_map(fn (string $header): int => max(10, mb_strwidth($header) + 4), $headers);
                $dateStyles = array_map(fn (string $format): Style => (new Style)->setFormat($format), $dateFormats);
                $textStyle = (new Style)->setShouldWrapText();
                $write(function (array $values) use ($writer, $dateStyles, $textStyle, &$widths): void {
                    $cells = [];
                    foreach ($values as $index => $value) {
                        $width = $value instanceof DateTimeInterface
                            ? strlen($dateStyles[$index]->getFormat()) + 4
                            : mb_strwidth((string) $value) + 3;
                        $widths[$index] = max($widths[$index], min(64, $width));
                        $cells[] = is_string($value)
                            ? new StringCell($value, $textStyle)
                            : Cell::fromValue($value, $dateStyles[$index] ?? null);
                    }
                    $writer->addRow(new Row($cells));
                });

                foreach ($writer->getSheets() as $sheet) {
                    foreach ($widths as $index => $width) {
                        $sheet->setColumnWidth($width, $index + 1);
                    }
                }
            } finally {
                $writer->close();
            }
        }, $filename.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
    }
}
