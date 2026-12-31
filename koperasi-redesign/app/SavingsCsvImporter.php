<?php

namespace App;

use App\Events\MemberDataChanged;
use App\Models\Anggota;
use App\Models\SimpananTransaksi;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Reader\Exception\ReaderException;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Reader\XLSX\Sheet;

class SavingsCsvImporter
{
    public const PREVIEW_TTL_MINUTES = 30;

    public const MONTH_COLUMNS = ['jan', 'feb', 'mar', 'apr', 'mei', 'jun', 'jul', 'agst', 'sept', 'okt', 'nov', 'des'];

    public const HEADERS = ['nip', 'jenis', 'jumlah', 'tanggal', 'keterangan'];

    public function preview(string $path): array
    {
        abort_unless(auth()->user()?->isSavingsUnitHead(), 403);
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

        return $this->previewCsv($stream);
    }

    /** @param resource $stream */
    private function previewCsv($stream): array
    {
        try {
            $header = fgetcsv($stream, 0, ',', '"', '');
            if ($header === false) {
                throw ValidationException::withMessages(['csv' => 'CSV kosong.']);
            }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');
            $header = array_map(fn (?string $value): string => strtolower(trim($value ?? '')), $header);
            if (count($header) !== count(self::HEADERS) || count(array_unique($header)) !== count(self::HEADERS) || array_diff(self::HEADERS, $header)) {
                throw ValidationException::withMessages(['csv' => 'Kolom CSV harus nip, jenis, jumlah, tanggal, keterangan.']);
            }

            $rows = [];
            $errors = [];
            $seen = [];
            $line = 1;
            while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $line++;
                if ($line > 10001) {
                    throw ValidationException::withMessages(['csv' => 'CSV maksimal 10000 baris.']);
                }
                if ($values === [null]) {
                    continue;
                }

                $data = count($values) === count(self::HEADERS) && mb_check_encoding(implode('', $values), 'UTF-8')
                    ? array_combine($header, array_map('trim', $values))
                    : null;
                if ($data !== null && str_starts_with($data['keterangan'], 'CONTOH')) {
                    continue;
                }

                $reason = $data === null ? 'Jumlah kolom atau encoding tidak sesuai.' : null;
                $member = null;
                $validated = null;
                if ($reason === null) {
                    $member = MemberImportLookup::resolve([$data['nip']])->get($data['nip']);
                    if ($member === null) {
                        $reason = 'NIP/NRP tidak dikenal.';
                    } else {
                        try {
                            $validated = app(AdminSavings::class)->validate([
                                'anggota_id' => $member->id,
                                'jenis' => $data['jenis'],
                                'tipe' => 'setor',
                                'nominal' => $data['jumlah'],
                                'tanggal' => $data['tanggal'],
                                'keterangan' => $data['keterangan'],
                            ]);
                            $duplicateKey = implode('|', [$member->id, $validated['jenis'], $validated['nominal'], $validated['tanggal']]);
                            $duplicate = isset($seen[$duplicateKey]) || $member->simpananTransaksis()
                                ->where('jenis', $validated['jenis'])
                                ->where('nominal', $validated['nominal'])
                                ->whereDate('tanggal', $validated['tanggal'])
                                ->exists();
                            if ($duplicate) {
                                $reason = 'sudah ada';
                            } else {
                                $seen[$duplicateKey] = true;
                            }
                        } catch (ValidationException $exception) {
                            $reason = implode('; ', $exception->validator->errors()->all());
                        }
                    }
                }

                if ($reason !== null) {
                    $errors[] = ['row' => $line, 'reason' => $reason];
                    $rows[] = [
                        'row' => $line,
                        'nip' => $data['nip'] ?? '',
                        'member_name' => $member?->nama,
                        'kind' => 'error',
                        'reason' => $reason,
                        'data' => $data,
                    ];

                    continue;
                }

                $rows[] = [
                    'row' => $line,
                    'nip' => $data['nip'],
                    'member_name' => $member->nama,
                    'kind' => 'valid',
                    'reason' => null,
                    'data' => [
                        'anggota_id' => $member->id,
                        'nip' => $data['nip'],
                        'jenis' => $validated['jenis'],
                        'nominal' => $validated['nominal'],
                        'tanggal' => $validated['tanggal'],
                        'keterangan' => $validated['keterangan'],
                    ],
                ];
            }

            $valid = array_values(array_filter($rows, fn (array $row): bool => $row['kind'] === 'valid'));

            return [
                'rows' => $rows,
                'valid' => $valid,
                'errors' => $errors,
                'counts' => ['valid' => count($valid), 'errors' => count($errors)],
            ];
        } finally {
            fclose($stream);
        }
    }

    private function previewWorkbook(string $path): array
    {
        $stream = tmpfile();
        if ($stream === false) {
            throw ValidationException::withMessages(['csv' => 'File impor sementara tidak dapat dibuat.']);
        }

        $reader = new Reader;
        $found = false;
        $standardFound = false;
        $count = 0;

        try {
            fputcsv($stream, self::HEADERS, ',', '"', '');
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                $name = $sheet->getName();
                $year = null;
                if (strtolower($name) === 'setoran') {
                    if ($found) {
                        throw ValidationException::withMessages(['csv' => 'Gunakan templat setoran atau sheet koperasi pada file terpisah.']);
                    }
                    $this->writeStandardSheet($sheet, $stream);
                    $found = $standardFound = true;

                    continue;
                }
                if (strtolower($name) === 'simpanan_pokok') {
                    $type = 'pokok';
                } elseif (preg_match('/^simpanan_wajib_(\d{4})$/iD', $name, $matches) && (int) $matches[1] >= 1900 && (int) $matches[1] <= 9998) {
                    $type = 'wajib';
                    $year = (int) $matches[1];
                } else {
                    continue;
                }
                if ($standardFound) {
                    throw ValidationException::withMessages(['csv' => 'Gunakan templat setoran atau sheet koperasi pada file terpisah.']);
                }

                $found = true;
                $headers = [];
                foreach ($sheet->getRowIterator() as $line => $row) {
                    $values = $row->toArray();
                    if ($headers === []) {
                        $headers = array_map(fn (mixed $value): string => is_string($value) ? strtolower(trim($value)) : '', $values);
                        $required = ['nrp_nip', ...($year === null ? ['tanggal', 'jumlah'] : self::MONTH_COLUMNS)];
                        foreach ($required as $key) {
                            if (count(array_keys($headers, $key, true)) !== 1) {
                                throw ValidationException::withMessages(['csv' => 'Periksa kolom '.$key.' pada sheet '.$name.'.']);
                            }
                        }
                        $headers = array_flip($headers);

                        continue;
                    }

                    $nip = $values[$headers['nrp_nip']] ?? '';
                    if (! is_string($nip) && (! is_int($nip) || abs($nip) >= 1e15)) {
                        $nip = '';
                    }
                    if ($year === null) {
                        $date = $values[$headers['tanggal']] ?? '';
                        $amount = $values[$headers['jumlah']] ?? '';
                        $entries = [[
                            match (true) {
                                $date instanceof DateTimeInterface => $date->format('Y-m-d'),
                                is_string($date) => $date,
                                default => '',
                            },
                            $amount,
                        ]];
                    } else {
                        $entries = [];
                        foreach (self::MONTH_COLUMNS as $index => $month) {
                            $amount = $values[$headers[$month]] ?? '';
                            if (is_scalar($amount) && trim((string) $amount) !== '' && (string) $amount !== '0') {
                                $entries[] = [CarbonImmutable::create($year, $index + 1, 1)->endOfMonth()->toDateString(), $amount];
                            }
                        }
                    }
                    foreach ($entries as [$date, $amount]) {
                        if (++$count > 10000) {
                            throw ValidationException::withMessages(['csv' => 'Excel maksimal menghasilkan 10000 baris transaksi.']);
                        }
                        $note = $name.' · baris '.$line.($year === null ? '' : ' · tanggal pencatatan akhir bulan');
                        fputcsv($stream, [$nip, $type, is_scalar($amount) ? $amount : '', $date, $note], ',', '"', '');
                    }
                }
            }
            if (! $found) {
                throw ValidationException::withMessages(['csv' => 'Tidak ada sheet setoran yang bisa dibaca. Gunakan template impor.']);
            }
        } catch (IOException|ReaderException) {
            fclose($stream);
            throw ValidationException::withMessages(['csv' => 'File Excel tidak dapat dibaca.']);
        } catch (ValidationException $exception) {
            fclose($stream);
            throw $exception;
        } finally {
            $reader->close();
        }

        rewind($stream);

        return $this->previewCsv($stream);
    }

    /** @param resource $stream */
    private function writeStandardSheet(Sheet $sheet, $stream): void
    {
        ftruncate($stream, 0);
        rewind($stream);
        $nipColumn = null;
        $dateColumn = null;
        $columnCount = 0;
        $line = 0;
        foreach ($sheet->getRowIterator() as $row) {
            if (++$line > 10001) {
                throw ValidationException::withMessages(['csv' => 'Excel maksimal berisi 10000 baris setoran.']);
            }
            $values = $row->toArray();
            if ($line === 1) {
                $headers = array_map(static fn (mixed $value): string => is_string($value) ? strtolower(trim($value)) : '', $values);
                $nipColumn = array_search('nip', $headers, true);
                $dateColumn = array_search('tanggal', $headers, true);
                $columnCount = count($headers);
            } else {
                $values = array_pad($values, $columnCount, '');
                $nip = $nipColumn === false ? null : ($values[$nipColumn] ?? null);
                if (is_float($nip) || (is_int($nip) && abs($nip) >= 1e15)) {
                    $values[$nipColumn] = '';
                }
                if ($dateColumn !== false && ($values[$dateColumn] ?? null) instanceof DateTimeInterface) {
                    $values[$dateColumn] = $values[$dateColumn]->format('Y-m-d');
                }
            }
            $values = array_map(static fn (mixed $value): string => is_string($value) || is_int($value) || is_float($value) ? (string) $value : '', $values);
            fputcsv($stream, $values, ',', '"', '');
        }
    }

    public function storePreview(array $preview): string
    {
        abort_unless(auth()->user()?->isSavingsUnitHead(), 403);
        $this->clearPendingPreview();
        $token = Str::random(48);
        $path = $this->previewPath($token);

        try {
            Storage::disk('local')->put($path, json_encode($preview, JSON_THROW_ON_ERROR));
        } catch (JsonException $exception) {
            throw new \RuntimeException('Pratinjau impor tidak dapat disimpan.', previous: $exception);
        }

        session()->put('savings_import_preview', ['token' => $token, 'created_at' => now()->timestamp]);

        return $token;
    }

    public function pendingPreview(?string $token): ?array
    {
        abort_unless(auth()->user()?->isSavingsUnitHead(), 403);
        if (! $this->isPendingToken($token)) {
            return null;
        }

        $pending = session()->get('savings_import_preview');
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
        abort_unless(auth()->user()?->isSavingsUnitHead(), 403);

        if ($this->isPendingToken($token)) {
            Storage::disk('local')->delete($this->previewPath($token));
        }

        $this->forgetPendingPreview($token);
    }

    public function confirm(string $token): array
    {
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
            return DB::transaction(function () use ($preview): array {
                $count = 0;
                $seen = [];
                $latestTransactions = [];
                $members = MemberImportLookup::resolve(collect($preview['valid'])->pluck('data.nip'));

                foreach ($preview['valid'] as $row) {
                    $data = $row['data'];
                    $member = Anggota::query()->with('user')->lockForUpdate()->find($data['anggota_id']);
                    if ($member === null || $members->get($data['nip'])?->id !== $member->id
                        || $member->user?->role !== 'anggota' || ! in_array($data['nip'], [$member->nomor_anggota, $member->user->nip], true)) {
                        throw ValidationException::withMessages(['preview' => 'Data anggota berubah sejak pratinjau. Unggah file kembali.']);
                    }

                    $duplicateKey = implode('|', [$member->id, $data['jenis'], $data['nominal'], $data['tanggal']]);
                    $duplicate = isset($seen[$duplicateKey]) || $member->simpananTransaksis()
                        ->where('jenis', $data['jenis'])
                        ->where('nominal', $data['nominal'])
                        ->whereDate('tanggal', $data['tanggal'])
                        ->exists();
                    if ($duplicate) {
                        throw ValidationException::withMessages(['preview' => 'Data transaksi berubah sejak pratinjau (baris '.$row['row'].' sudah ada). Unggah file kembali.']);
                    }
                    $seen[$duplicateKey] = true;

                    $transaction = SimpananTransaksi::create([
                        'anggota_id' => $member->id,
                        'jenis' => $data['jenis'],
                        'tipe' => 'setor',
                        'nominal' => $data['nominal'],
                        'tanggal' => $data['tanggal'],
                        'keterangan' => $data['keterangan'],
                        'sumber' => 'potong_gaji',
                    ]);
                    $latestTransactions[$member->id] = $transaction->id;
                    $count++;
                }

                foreach ($latestTransactions as $memberId => $transactionId) {
                    event(new MemberDataChanged($memberId, 'savings.diimpor', $transactionId));
                }

                return ['created' => $count, 'skipped' => count($preview['errors']), 'errors' => $preview['errors']];
            });
        } finally {
            Storage::disk('local')->delete($claimPath);
        }
    }

    private function isPendingToken(?string $token): bool
    {
        return is_string($token)
            && preg_match('/\A[a-zA-Z0-9]{48}\z/', $token) === 1
            && session()->get('savings_import_preview.token') === $token;
    }

    private function previewPath(string $token): string
    {
        return 'admin-imports/savings-preview-'.$token.'.json';
    }

    private function forgetPendingPreview(string $token): void
    {
        if (session()->get('savings_import_preview.token') === $token) {
            session()->forget('savings_import_preview');
        }
    }

    private function clearPendingPreview(): void
    {
        $pending = session()->get('savings_import_preview');
        if (is_array($pending) && isset($pending['token']) && $this->isPendingToken($pending['token'])) {
            Storage::disk('local')->delete($this->previewPath($pending['token']));
        }
        session()->forget('savings_import_preview');
    }
}
