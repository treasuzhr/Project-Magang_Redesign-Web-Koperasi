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
    public const PROFILE_HEADERS = ['NAMA', 'JABAT', 'KD_PKT', 'TGL_MSK', 'STATUS', 'PANGKAT', 'NO_ANGG', 'uker_kode'];

    public const ACCOUNT_HEADERS = ['NO_ANGG', 'username'];

    public function preview(string $path): array
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
        $reader = new Reader;
        $sheets = [];
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                $name = strtolower($sheet->getName());
                if ($name === 'm_anggota' || $name === 'user') {
                    $headers = $name === 'm_anggota' ? ['NAMA', 'TGL_MSK', 'STATUS', 'NO_ANGG'] : self::ACCOUNT_HEADERS;
                    $fields = $name === 'm_anggota' ? [...$headers, 'JABAT', 'PANGKAT'] : $headers;
                    $sheets[$name] = $this->rows($sheet, $headers, $fields);
                }
            }
        } catch (IOException|ReaderException) {
            throw ValidationException::withMessages(['file' => 'File Excel tidak dapat dibaca.']);
        } finally {
            $reader->close();
        }

        if (! isset($sheets['m_anggota'], $sheets['user'])) {
            throw ValidationException::withMessages(['file' => 'File harus berisi sheet m_anggota dan user.']);
        }

        $accounts = collect($sheets['user'])->groupBy('NO_ANGG');
        $profileCounts = array_count_values(array_column($sheets['m_anggota'], 'NO_ANGG'));
        $usernameCounts = array_count_values(array_map('mb_strtolower', array_column($sheets['user'], 'username')));
        $preview = [];
        foreach ($sheets['m_anggota'] as $line => $profile) {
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
                $username === '' => 'Username wajib diisi sebagai teks di sheet user.',
                $usernameCounts[mb_strtolower($username)] > 1 => 'Username muncul lebih dari sekali di sheet user.',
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

    private function rows(Sheet $sheet, array $required, array $fields): array
    {
        $columns = [];
        $rows = [];
        foreach ($sheet->getRowIterator() as $line => $row) {
            $values = $row->toArray();
            if ($columns === []) {
                $headers = array_map(fn (mixed $value): string => is_string($value) ? strtoupper(trim($value)) : '', $values);
                foreach ($fields as $field) {
                    $indexes = array_keys($headers, strtoupper($field), true);
                    if (count($indexes) > 1 || ($indexes === [] && in_array($field, $required, true))) {
                        throw ValidationException::withMessages(['file' => 'Periksa kolom '.$field.' pada sheet '.$sheet->getName().'.']);
                    }
                    $columns[$field] = $indexes[0] ?? null;
                }

                continue;
            }
            if (count($rows) >= 2000) {
                throw ValidationException::withMessages(['file' => 'Setiap sheet maksimal 2000 baris.']);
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
            throw ValidationException::withMessages(['file' => 'Header sheet '.$sheet->getName().' tidak ditemukan.']);
        }

        return $rows;
    }
}
