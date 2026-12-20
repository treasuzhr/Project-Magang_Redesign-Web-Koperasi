<?php

namespace App;

use App\Models\Anggota;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Reader\Exception\ReaderException;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Reader\XLSX\Sheet;

class MemberWorkbookImporter
{
    public const PROFILE_HEADERS = ['NAMA', 'JABAT', 'KD_PKT', 'TGL_MSK', 'STATUS', 'PANGKAT', 'NO_ANGG', 'username'];

    private const ACCOUNT_HEADERS = ['NO_ANGG', 'username'];

    public function preview(string $path): array
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'csv') {
            $required = ['NAMA', 'TGL_MSK', 'STATUS', 'NO_ANGG', 'username'];
            $profiles = $this->rows(ImportFile::csvRows($path), $required, [...$required, 'JABAT', 'PANGKAT'], 'CSV');

            return $this->buildPreview($profiles['rows'], $profiles['rows'], 'CSV');
        }

        $reader = new Reader;
        $sheets = [];
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                $name = strtolower($sheet->getName());
                if ($name === 'm_anggota' || $name === 'user') {
                    $headers = $name === 'm_anggota' ? ['NAMA', 'TGL_MSK', 'STATUS', 'NO_ANGG'] : self::ACCOUNT_HEADERS;
                    $fields = $name === 'm_anggota' ? [...$headers, 'JABAT', 'PANGKAT', 'username'] : $headers;
                    $sheets[$name] = $this->rows($this->sheetRows($sheet), $headers, $fields, 'sheet '.$sheet->getName());
                }
            }
        } catch (IOException|ReaderException) {
            throw ValidationException::withMessages(['file' => 'File Excel tidak dapat dibaca.']);
        } finally {
            $reader->close();
        }

        if (! isset($sheets['m_anggota'])) {
            throw ValidationException::withMessages(['file' => 'File harus berisi sheet m_anggota.']);
        }

        $profiles = $sheets['m_anggota'];
        $legacyFormat = isset($sheets['user']);
        if (! $legacyFormat && ! in_array('username', $profiles['columns'], true)) {
            throw ValidationException::withMessages(['file' => 'Isi kolom username di sheet m_anggota atau gunakan sheet user dari templat lama.']);
        }

        return $this->buildPreview($profiles['rows'], $sheets['user']['rows'] ?? $profiles['rows'], $legacyFormat ? 'sheet user' : 'sheet m_anggota');
    }

    private function buildPreview(array $profiles, array $accountRows, string $accountSheet): array
    {
        $accounts = collect($accountRows)->groupBy('NO_ANGG');
        $profileCounts = array_count_values(array_column($profiles, 'NO_ANGG'));
        $usernameCounts = array_count_values(array_map('mb_strtolower', array_column($accountRows, 'username')));
        $preview = [];
        foreach ($profiles as $line => $profile) {
            $number = $profile['NO_ANGG'];
            $matches = $accounts->get($number, collect());
            $username = $matches->first()['username'] ?? '';
            $data = [
                'nip' => $username,
                'nomor_anggota' => $number,
                'nama' => $profile['NAMA'],
                'jabatan' => $profile['JABAT'] ?: null,
                'pangkat_golongan' => $profile['PANGKAT'] ?: null,
                'tanggal_masuk' => $profile['TGL_MSK'],
                'status' => mb_strtolower($profile['STATUS']),
            ];
            $reason = match (true) {
                $number === '' => 'NO_ANGG wajib diisi sebagai teks.',
                $profileCounts[$number] > 1 => 'NO_ANGG muncul lebih dari sekali di m_anggota.',
                $matches->count() !== 1 => 'NO_ANGG harus punya tepat satu pasangan di sheet user.',
                $username === '' => 'Username wajib diisi sebagai teks di '.$accountSheet.'.',
                $usernameCounts[mb_strtolower($username)] > 1 => 'Username muncul lebih dari sekali di '.$accountSheet.'.',
                default => $this->rowError($data),
            };
            $preview[] = ['line' => $line, 'data' => $data, 'reason' => $reason];
        }

        return $preview;
    }

    public function confirm(array $rows): int
    {
        abort_unless(auth()->user()?->role === 'admin', 403);

        return DB::transaction(function () use ($rows): int {
            $created = 0;
            foreach ($rows as $row) {
                if ($row['reason'] !== null) {
                    continue;
                }
                if ($this->rowError($row['data']) !== null) {
                    throw ValidationException::withMessages(['file' => 'Data anggota berubah sejak pratinjau. Unggah file kembali.']);
                }
                app(AdminMemberAccounts::class)->create($row['data'] + ['password' => Str::random(40)]);
                $created++;
            }

            return $created;
        });
    }

    private function rowError(array $data): ?string
    {
        if (User::query()->where('nip', $data['nip'])->exists() || Anggota::query()->where('nomor_anggota', $data['nomor_anggota'])->exists()) {
            return 'Nomor anggota atau username sudah dipakai. Data yang ada dilewati.';
        }

        $validator = Validator::make($data, [
            'nip' => ['required', 'string', 'max:255'],
            'nomor_anggota' => ['required', 'string', 'max:255'],
            'nama' => ['required', 'string', 'max:255'],
            'jabatan' => ['nullable', 'string', 'max:255'],
            'pangkat_golongan' => ['nullable', 'string', 'max:255'],
            'tanggal_masuk' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(Anggota::STATUSES)],
        ], [
            'tanggal_masuk.required' => 'TGL_MSK wajib diisi.',
            'tanggal_masuk.date_format' => 'TGL_MSK harus berupa tanggal Excel atau YYYY-MM-DD.',
            'status.required' => 'STATUS wajib diisi.',
            'status.in' => 'STATUS harus aktif, keluar, pensiun, atau pindah.',
        ]);

        return $validator->fails() ? $validator->errors()->first() : null;
    }

    private function sheetRows(Sheet $sheet): iterable
    {
        foreach ($sheet->getRowIterator() as $line => $row) {
            yield $line => $row->toArray();
        }
    }

    private function rows(iterable $source, array $required, array $fields, string $sourceLabel): array
    {
        $columns = [];
        $rows = [];
        foreach ($source as $line => $values) {
            if ($columns === []) {
                $headers = array_map(fn (mixed $value): string => is_string($value) ? strtoupper(trim($value)) : '', $values);
                foreach ($fields as $field) {
                    $indexes = array_keys($headers, strtoupper($field), true);
                    if (count($indexes) > 1 || ($indexes === [] && in_array($field, $required, true))) {
                        throw ValidationException::withMessages(['file' => 'Periksa kolom '.$field.' pada '.$sourceLabel.'.']);
                    }
                    $columns[$field] = $indexes[0] ?? null;
                }

                continue;
            }
            if ($line > 2001) {
                throw ValidationException::withMessages(['file' => 'Setiap file CSV atau sheet maksimal 2000 baris.']);
            }
            if ($values === [null]) {
                continue;
            }
            if (! mb_check_encoding(array_filter($values, 'is_string'), 'UTF-8')) {
                throw ValidationException::withMessages(['file' => 'Teks harus menggunakan UTF-8 pada '.$sourceLabel.'.']);
            }
            foreach ($columns as $field => $index) {
                $value = $index === null ? null : ($values[$index] ?? null);
                $rows[$line][$field] = match (true) {
                    is_string($value) => trim($value),
                    $field === 'TGL_MSK' && $value instanceof DateTimeInterface => $value->format('Y-m-d'),
                    in_array($field, ['NO_ANGG', 'username'], true) && is_int($value) && abs($value) < 1e15 => (string) $value,
                    default => '',
                };
            }
        }

        if ($columns === []) {
            throw ValidationException::withMessages(['file' => 'Header '.$sourceLabel.' tidak ditemukan.']);
        }

        return ['columns' => array_keys(array_filter($columns, fn (?int $index): bool => $index !== null)), 'rows' => $rows];
    }
}
