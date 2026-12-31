<?php

namespace App;

use App\Models\Anggota;
use App\Models\ShuAnggota;
use App\Models\ShuKomponen;
use App\Models\ShuPeriode;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Reader\Exception\ReaderException;
use OpenSpout\Reader\XLSX\Reader;

class ShuCsvImporter
{
    public const HEADERS = [
        'nip', 'tahun', 'simpanan_pokok', 'simpanan_wajib', 'shu_simpanan_wajib',
        'simpanan_sukarela', 'shu_simpanan_sukarela', 'jumlah_belanja', 'shu_belanja',
        'jasa_sipa_angg', 'shu_jasa_sipa_angg', 'jasa_sipa_sus', 'shu_jasa_sipa_sus',
        'shu_jasa_umum', 'total_shu',
    ];

    public const COOPERATIVE_COLUMNS = [
        'NRP_NIP' => 'nip',
        'SIMP_POKOK' => 'simpanan_pokok',
        'JML_TAB_WAJIB' => 'simpanan_wajib',
        'SHU_TAB_WAJIB_POKOK' => 'shu_simpanan_wajib',
        'JML_TAB_USIPA' => 'simpanan_sukarela',
        'SHU_TAB_USIPA' => 'shu_simpanan_sukarela',
        'JML_BELANJA' => 'jumlah_belanja',
        'SHU_BELANJA' => 'shu_belanja',
        'JML_JASA_SIPA_ANGG' => 'jasa_sipa_angg',
        'SHU_SIPA_ANGG' => 'shu_jasa_sipa_angg',
        'JML_JASA_SIPA_SUS' => 'jasa_sipa_sus',
        'SHU_SIPA_SUS' => 'shu_jasa_sipa_sus',
        'SHU_JASA_UMUM' => 'shu_jasa_umum',
        'JML_SHU_SELURUHNYA' => 'total_shu',
        'TAHUN' => 'tahun',
    ];

    public const TOTAL_TOLERANCE = 10;

    public const PREVIEW_TTL_MINUTES = 30;

    private const SHU_FIELDS = [
        'shu_simpanan_wajib',
        'shu_simpanan_sukarela',
        'shu_belanja',
        'shu_jasa_sipa_angg',
        'shu_jasa_sipa_sus',
        'shu_jasa_umum',
    ];

    private const ALLOCATIONS = [
        'simpanan_pokok_wajib' => ['unit' => 'toko', 'base' => null, 'shu' => 'shu_simpanan_wajib'],
        'simpanan_sukarela' => ['unit' => 'usipa', 'base' => 'simpanan_sukarela', 'shu' => 'shu_simpanan_sukarela'],
        'belanja' => ['unit' => 'toko', 'base' => 'jumlah_belanja', 'shu' => 'shu_belanja'],
        'jasa_usipa_anggota' => ['unit' => 'usipa', 'base' => 'jasa_sipa_angg', 'shu' => 'shu_jasa_sipa_angg'],
        'jasa_usipa_khusus' => ['unit' => 'usipa_khusus', 'base' => 'jasa_sipa_sus', 'shu' => 'shu_jasa_sipa_sus'],
        'jasa_umum' => ['unit' => 'jasa_umum', 'base' => null, 'shu' => 'shu_jasa_umum'],
        'impor_selisih' => ['unit' => 'jasa_umum', 'base' => null, 'shu' => null],
    ];

    public function preview(string $path): array
    {
        abort_unless(auth()->user()?->role === 'admin', 403);

        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'xlsx') {
            return $this->previewWorkbook($path);
        }

        if (! is_file($path) || ! is_readable($path)) {
            throw ValidationException::withMessages(['csv' => 'File CSV tidak dapat dibaca.']);
        }

        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw ValidationException::withMessages(['csv' => 'File CSV tidak dapat dibuka.']);
        }

        try {
            $header = fgetcsv($stream, 0, ',', '"', '');
            if ($header === false) {
                throw ValidationException::withMessages(['csv' => 'CSV kosong.']);
            }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');
            $header = array_map(fn (?string $value): string => strtolower(trim($value ?? '')), $header);
            if ($header !== self::HEADERS) {
                throw ValidationException::withMessages(['csv' => 'Urutan dan nama kolom CSV tidak sesuai template SHU.']);
            }

            $parsedRows = [];
            $line = 1;
            while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $line++;
                if ($line > 10001) {
                    throw ValidationException::withMessages(['csv' => 'CSV maksimal 10000 baris.']);
                }
                if ($values === [null]) {
                    continue;
                }

                if (isset($values[0]) && str_starts_with(mb_strtoupper(trim((string) $values[0])), 'CONTOH')) {
                    continue;
                }

                $parsedRows[] = [
                    'line' => $line,
                    'data' => count($values) === count(self::HEADERS) && mb_check_encoding(implode('', $values), 'UTF-8')
                        ? array_combine(self::HEADERS, array_map('trim', $values))
                        : null,
                ];
            }
        } finally {
            fclose($stream);
        }

        return $this->validateRows($parsedRows);
    }

    private function previewWorkbook(string $path): array
    {
        $reader = new Reader;
        $workbookRows = null;
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                $columns = [];
                $parsedRows = [];
                foreach ($sheet->getRowIterator() as $line => $row) {
                    $values = $row->toArray();
                    if ($columns === []) {
                        $headers = array_map(fn (mixed $value): string => is_string($value) ? strtoupper(trim($value)) : '', $values);
                        if (array_diff(array_keys(self::COOPERATIVE_COLUMNS), $headers) !== []) {
                            break;
                        }
                        if ($workbookRows !== null) {
                            throw ValidationException::withMessages(['csv' => 'File Excel harus berisi satu sheet SHU per unggahan.']);
                        }
                        foreach (self::COOPERATIVE_COLUMNS as $header => $field) {
                            $indexes = array_keys($headers, $header, true);
                            if (count($indexes) !== 1) {
                                throw ValidationException::withMessages(['csv' => 'Kolom '.$header.' muncul lebih dari sekali.']);
                            }
                            $columns[$field] = $indexes[0];
                        }

                        continue;
                    }

                    if (count($parsedRows) >= 10000) {
                        throw ValidationException::withMessages(['csv' => 'Excel maksimal 10000 baris SHU.']);
                    }
                    $data = [];
                    foreach ($columns as $field => $index) {
                        $value = $values[$index] ?? '';
                        $data[$field] = is_string($value) || is_int($value) || is_float($value) ? trim((string) $value) : '';
                    }
                    if ($data['jasa_sipa_angg'] === '' && $data['shu_jasa_sipa_angg'] === '') {
                        $data['jasa_sipa_angg'] = $data['shu_jasa_sipa_angg'] = '0';
                    }
                    $nipValue = $values[$columns['nip']] ?? null;
                    if ((is_int($nipValue) || is_float($nipValue)) && abs($nipValue) >= 1e15) {
                        $data['nip'] = '';
                    }
                    if (mb_strtoupper($data['nip']) !== 'CONTOH') {
                        $parsedRows[] = ['line' => $line, 'data' => $data];
                    }
                }
                if ($columns !== []) {
                    $workbookRows = $parsedRows;
                }
            }
        } catch (IOException|ReaderException) {
            throw ValidationException::withMessages(['csv' => 'File Excel tidak dapat dibaca.']);
        } finally {
            $reader->close();
        }

        if ($workbookRows === null) {
            throw ValidationException::withMessages(['csv' => 'Tidak ditemukan sheet dengan kolom SHU koperasi.']);
        }

        return $this->validateRows($workbookRows);
    }

    public function storePreview(array $preview): string
    {
        $this->clearPendingPreview();
        $token = Str::random(48);
        $path = $this->previewPath($token);

        try {
            Storage::disk('local')->put($path, json_encode($preview, JSON_THROW_ON_ERROR));
        } catch (JsonException $exception) {
            throw new \RuntimeException('Pratinjau impor tidak dapat disimpan.', previous: $exception);
        }

        session()->put('shu_import_preview', ['token' => $token, 'created_at' => now()->timestamp]);

        return $token;
    }

    public function pendingPreview(?string $token): ?array
    {
        if (! $this->isPendingToken($token)) {
            return null;
        }

        $pending = session()->get('shu_import_preview');
        if ($pending === null || now()->timestamp - $pending['created_at'] > self::PREVIEW_TTL_MINUTES * 60) {
            $this->clearPendingPreview();

            return null;
        }

        $path = $this->previewPath($token);
        if (! Storage::disk('local')->exists($path)) {
            $this->clearPendingPreview();

            return null;
        }

        return json_decode(Storage::disk('local')->get($path), true, 512, JSON_THROW_ON_ERROR);
    }

    public function cancel(string $token): void
    {
        abort_unless(auth()->user()?->role === 'admin', 403);

        if ($this->isPendingToken($token)) {
            Storage::disk('local')->delete($this->previewPath($token));
        }

        $this->forgetPendingPreview($token);
    }

    public function confirm(string $token): array
    {
        abort_unless(auth()->user()?->role === 'admin', 403);

        $preview = $this->pendingPreview($token);
        if ($preview === null) {
            throw ValidationException::withMessages(['preview' => 'Pratinjau impor sudah kedaluwarsa atau sudah digunakan. Unggah file kembali.']);
        }

        if ($preview['valid'] === []) {
            throw ValidationException::withMessages(['preview' => 'Tidak ada baris valid untuk diimpor.']);
        }

        $sourcePath = $this->previewPath($token);
        $claimPath = $sourcePath.'.processing';
        if (! Storage::disk('local')->move($sourcePath, $claimPath)) {
            $this->forgetPendingPreview($token);
            throw ValidationException::withMessages(['preview' => 'Pratinjau impor sudah digunakan. Unggah file kembali.']);
        }
        $this->forgetPendingPreview($token);

        try {
            $result = DB::transaction(function () use ($preview): array {
                $yearRecords = [];
                $years = collect($preview['valid'])->pluck('year')->unique()->sort()->values();

                foreach ($years as $year) {
                    $period = ShuPeriode::query()->where('tahun', $year)->lockForUpdate()->first();
                    if ($period === null) {
                        $period = ShuPeriode::create(['tahun' => $year, 'status' => 'draft', 'shu_bersih' => 0, 'parameter' => []]);
                    }
                    if ($period->status === 'ditetapkan') {
                        throw ValidationException::withMessages(['preview' => 'Tahun '.$year.' sudah ditetapkan dan terkunci. Pratinjau dibatalkan; unggah ulang setelah memperbaiki file.']);
                    }
                    $yearRecords[$year] = $period;
                }

                $counts = ['created' => 0, 'updated' => 0];
                $members = MemberImportLookup::resolve(collect($preview['valid'])->pluck('nip'));
                foreach ($preview['valid'] as $row) {
                    $period = $yearRecords[$row['year']];
                    $member = Anggota::query()->with('user')->lockForUpdate()->find($row['anggota_id']);
                    if ($member === null || $members->get($row['nip'])?->id !== $member->id
                        || $member->user?->role !== 'anggota' || ! in_array($row['nip'], [$member->nomor_anggota, $member->user->nip], true)) {
                        throw ValidationException::withMessages(['preview' => 'Data anggota berubah sejak pratinjau. Unggah file kembali.']);
                    }
                    $isUpdate = ShuAnggota::query()
                        ->where('shu_periode_id', $period->id)
                        ->where('anggota_id', $member->id)
                        ->exists();
                    $this->persistMemberRow($period, $member, $row['values']);
                    $counts[$isUpdate ? 'updated' : 'created']++;
                }

                foreach ($yearRecords as $period) {
                    $this->refreshImportedPeriodTotal($period);
                }

                return $counts;
            });
        } finally {
            Storage::disk('local')->delete($claimPath);
        }

        return $result;
    }

    private function validateRows(array $parsedRows): array
    {
        $nips = collect($parsedRows)->pluck('data.nip');
        $years = collect($parsedRows)->pluck('data.tahun')->filter(fn ($year): bool => is_string($year) && ctype_digit($year))->map(fn (string $year): int => (int) $year)->unique();
        $members = MemberImportLookup::resolve($nips);
        $periods = ShuPeriode::query()->whereIn('tahun', $years)->get()->keyBy('tahun');
        $memberIds = $members->pluck('id');
        $periodIds = $periods->pluck('id');
        $allocations = DB::table('shu_anggotas')->whereIn('shu_periode_id', $periodIds)->whereIn('anggota_id', $memberIds)->get()
            ->groupBy(fn (object $allocation): string => $allocation->shu_periode_id.':'.$allocation->anggota_id);
        $seen = [];
        $rows = [];
        $valid = [];
        $counts = ['new' => 0, 'updated' => 0, 'errors' => 0];

        foreach ($parsedRows as $parsed) {
            $data = $parsed['data'];
            $reason = $data === null ? 'Jumlah kolom atau encoding tidak sesuai.' : $this->validateRowValues($data);
            $member = $data === null ? null : $members->get($data['nip']);
            $year = $data !== null && ctype_digit($data['tahun']) ? (int) $data['tahun'] : null;
            $period = $year === null ? null : $periods->get($year);

            if ($reason === null && $member === null) {
                $reason = 'NIP tidak terdaftar sebagai anggota.';
            }
            if ($reason === null && $period?->status === 'ditetapkan') {
                $reason = 'Tahun '.$year.' sudah Ditetapkan dan terkunci.';
            }
            $pair = $member !== null && $year !== null ? $year.':'.$member->id : null;
            if ($reason === null && $pair !== null && isset($seen[$pair])) {
                $reason = 'NIP dan tahun duplikat di dalam file.';
            }

            $old = null;
            $kind = 'error';
            $values = null;
            if ($reason === null && $member !== null && $year !== null) {
                $values = $this->numericValues($data);
                $group = $period === null ? collect() : $allocations->get($period->id.':'.$member->id, collect());
                $hasPrevious = $group->isNotEmpty();
                $old = $hasPrevious ? $this->oldValues($member, $year, $period, $group) : null;
                $kind = $hasPrevious ? 'updated' : 'new';
                $counts[$kind]++;
                $seen[$pair] = true;
                $valid[] = ['line' => $parsed['line'], 'anggota_id' => $member->id, 'nip' => $data['nip'], 'year' => $year, 'values' => $values, 'kind' => $kind];
            } else {
                $reason ??= 'Baris tidak valid.';
                $counts['errors']++;
            }

            $rows[] = [
                'line' => $parsed['line'],
                'nip' => $data['nip'] ?? '',
                'name' => $member?->nama,
                'year' => $data['tahun'] ?? '',
                'kind' => $kind,
                'reason' => $reason,
                'old' => $old,
                'new' => $values,
            ];
        }

        return ['counts' => $counts, 'rows' => $rows, 'valid' => $valid];
    }

    private function validateRowValues(array $data): ?string
    {
        if (trim($data['nip']) === '') {
            return 'NIP wajib diisi sebagai teks.';
        }
        if (! ctype_digit($data['tahun']) || (int) $data['tahun'] < 1900 || (int) $data['tahun'] > 9998) {
            return 'Tahun harus berupa angka antara 1900 dan 9998.';
        }

        foreach (array_slice(self::HEADERS, 2) as $column) {
            if (! ctype_digit($data[$column]) || BigInteger::of($data[$column])->isGreaterThan(PHP_INT_MAX)) {
                return 'Kolom '.$column.' harus berupa angka rupiah bulat tanpa pemisah dan tidak negatif.';
            }
        }

        if (BigInteger::of($data['simpanan_pokok'])->plus($data['simpanan_wajib'])->isGreaterThan(PHP_INT_MAX)) {
            return 'Jumlah Simpanan Pokok dan Simpanan Wajib melebihi batas angka yang didukung.';
        }

        $sum = BigInteger::zero();
        foreach (self::SHU_FIELDS as $field) {
            $sum = $sum->plus($data[$field]);
        }
        if ($sum->isGreaterThan(PHP_INT_MAX)) {
            return 'Jumlah seluruh komponen SHU melebihi batas angka yang didukung.';
        }
        $difference = BigInteger::of($data['total_shu'])->minus($sum)->abs();
        if ($difference->isGreaterThan(self::TOTAL_TOLERANCE)) {
            return 'Total SHU berbeda Rp '.$difference.' dari jumlah komponen; toleransi maksimal Rp '.self::TOTAL_TOLERANCE.'.';
        }

        return null;
    }

    private function numericValues(array $data): array
    {
        $values = [];
        foreach (array_slice(self::HEADERS, 1) as $column) {
            $values[$column] = (int) $data[$column];
        }

        return $values;
    }

    private function oldValues(Anggota $member, int $year, ShuPeriode $period, $allocations): array
    {
        $imported = $period->parameter['report']['import_rows'][$member->id] ?? null;
        if (is_array($imported)) {
            return $imported;
        }

        $byCode = $allocations->keyBy('kode_komponen');
        $balances = $period->parameter['report']['savings_breakdown'][$member->id] ?? [];
        foreach (['pokok', 'wajib'] as $type) {
            if (! array_key_exists($type, $balances)) {
                $balances[$type] = (int) $member->simpananTransaksis()->where('jenis', $type)->where('tanggal', '<=', $year.'-12-31')
                    ->selectRaw("COALESCE(SUM(CASE WHEN tipe = 'setor' THEN CAST(nominal AS SIGNED) ELSE -CAST(nominal AS SIGNED) END), 0) AS saldo")->value('saldo');
            }
        }
        $value = fn (string $code, string $field): int => (int) ($byCode->get($code)?->$field ?? 0);

        return [
            'tahun' => $year,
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
            'total_shu' => (int) $allocations->sum('shu'),
        ];
    }

    private function persistMemberRow(ShuPeriode $period, Anggota $member, array $values): void
    {
        $now = now();
        $componentRecords = [];
        foreach (self::ALLOCATIONS as $code => $definition) {
            $componentRecords[$code] = ShuKomponen::query()->firstOrCreate(
                ['shu_periode_id' => $period->id, 'kode' => $code],
                ['unit' => $definition['unit'], 'metode' => $code === 'impor_selisih' ? 'impor_rekonsiliasi' : 'impor', 'pool_nominal' => null],
            );
        }

        ShuAnggota::query()->where('shu_periode_id', $period->id)->where('anggota_id', $member->id)->delete();
        $base = (int) $values['simpanan_pokok'] + (int) $values['simpanan_wajib'];
        $rows = [];
        foreach (array_slice(self::ALLOCATIONS, 0, 6, true) as $code => $definition) {
            $amount = $definition['base'] === null
                ? ($code === 'simpanan_pokok_wajib' ? $base : null)
                : (int) $values[$definition['base']];
            $rows[] = [
                'shu_periode_id' => $period->id,
                'shu_komponen_id' => $componentRecords[$code]->id,
                'anggota_id' => $member->id,
                'kode_komponen' => $code,
                'jumlah_dasar' => $amount,
                'bulan_aktif' => null,
                'shu' => (int) $values[$definition['shu']],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $componentsTotal = BigInteger::zero();
        foreach (self::SHU_FIELDS as $field) {
            $componentsTotal = $componentsTotal->plus($values[$field]);
        }
        $difference = BigInteger::of($values['total_shu'])->minus($componentsTotal)->toInt();
        if ($difference !== 0) {
            $rows[] = [
                'shu_periode_id' => $period->id,
                'shu_komponen_id' => $componentRecords['impor_selisih']->id,
                'anggota_id' => $member->id,
                'kode_komponen' => 'impor_selisih',
                'jumlah_dasar' => null,
                'bulan_aktif' => null,
                'shu' => $difference,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('shu_anggotas')->insert($rows);
        $parameter = $period->parameter ?? [];
        $report = $parameter['report'] ?? [];
        $report['source'] = 'impor';
        $report['imported_at'] = $now->toIso8601String();
        $report['import_rows'][$member->id] = $values;
        $report['imported_totals'][$member->id] = (int) $values['total_shu'];
        $report['savings_breakdown'][$member->id] = [
            'pokok' => (int) $values['simpanan_pokok'],
            'wajib' => (int) $values['simpanan_wajib'],
        ];
        $parameter['report'] = $report;
        $period->update(['parameter' => $parameter]);
    }

    private function refreshImportedPeriodTotal(ShuPeriode $period): void
    {
        $total = BigInteger::zero();
        foreach ($period->shuAnggotas()->pluck('shu') as $amount) {
            $total = $total->plus((string) $amount);
        }
        if ($total->isNegative() || $total->isGreaterThan(PHP_INT_MAX)) {
            throw ValidationException::withMessages(['preview' => 'Total SHU untuk tahun '.$period->tahun.' melebihi kapasitas penyimpanan. Tidak ada perubahan yang disimpan.']);
        }

        $period->update(['shu_bersih' => $total->toInt()]);
    }

    private function previewPath(string $token): string
    {
        return 'admin-imports/shu-preview-'.$token.'.json';
    }

    private function isPendingToken(?string $token): bool
    {
        return is_string($token) && preg_match('/^[A-Za-z0-9]{48}$/', $token) === 1;
    }

    private function forgetPendingPreview(string $token): void
    {
        if (session()->get('shu_import_preview.token') === $token) {
            session()->forget('shu_import_preview');
        }
    }

    private function clearPendingPreview(): void
    {
        $pending = session()->get('shu_import_preview');
        if (is_array($pending) && $this->isPendingToken($pending['token'] ?? null)) {
            Storage::disk('local')->delete($this->previewPath($pending['token']));
        }
        session()->forget('shu_import_preview');
    }
}
