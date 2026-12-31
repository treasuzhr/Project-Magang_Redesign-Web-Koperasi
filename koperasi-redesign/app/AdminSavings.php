<?php

namespace App;

use App\Events\MemberDataChanged;
use App\Models\Anggota;
use App\Models\SimpananTransaksi;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminSavings
{
    public function record(array $input): SimpananTransaksi
    {
        abort_unless(auth()->user()?->isSavingsUnitHead(), 403);
        $data = $this->validate($input);
        // Aturan sementara: penarikan biasa hanya sukarela; pokok/wajib saat keluar. Konfirmasi ke pengurus.
        if ($data['tipe'] === 'tarik' && $data['jenis'] !== 'sukarela') {
            throw ValidationException::withMessages(['jenis' => 'Penarikan di sini hanya untuk simpanan sukarela.']);
        }

        return $this->persist($data);
    }

    public function validate(array $input): array
    {
        $types = SimpananTransaksi::recordableTypes($input['jenis'] ?? null);

        return Validator::make($input, [
            'anggota_id' => ['required', 'integer', Rule::exists('anggotas', 'id')],
            'jenis' => ['required', Rule::in(SimpananTransaksi::JENIS_LEDGER)], 'tipe' => ['required', Rule::in(array_keys($types))],
            'nominal' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'tanggal' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'keterangan' => ['nullable', 'string', 'max:2000'],
        ], ['tipe.in' => 'Tipe transaksi tidak valid untuk jenis simpanan ini.', 'nominal.min' => 'Jumlah harus lebih dari nol.', 'tanggal.before_or_equal' => 'Tanggal tidak boleh di masa depan.'])->validate();
    }

    public function correct(SimpananTransaksi $original, string $reason): SimpananTransaksi
    {
        abort_unless(auth()->user()?->isSavingsUnitHead(), 403);
        $data = Validator::make(['keterangan' => trim($reason)], ['keterangan' => ['required', 'string', 'max:1800']], ['keterangan.required' => 'Alasan koreksi wajib diisi.'])->validate();

        try {
            return DB::transaction(function () use ($original, $data): SimpananTransaksi {
                $original = SimpananTransaksi::query()->lockForUpdate()->findOrFail($original->getKey());

                if ($original->koreksi_dari_id !== null) {
                    throw ValidationException::withMessages(['keterangan' => 'Transaksi pembalik tidak dapat dikoreksi. Perbaiki dengan memasukkan ulang transaksi yang benar sebagai transaksi baru.']);
                }

                if ($original->dikoreksiOleh()->exists()) {
                    throw ValidationException::withMessages(['keterangan' => 'Transaksi ini sudah dikoreksi. Perbaiki dengan memasukkan ulang transaksi yang benar sebagai transaksi baru.']);
                }

                return $this->persist([
                    'anggota_id' => $original->anggota_id,
                    'jenis' => $original->jenis,
                    'tipe' => $original->tipe === 'setor' ? 'tarik' : 'setor',
                    'nominal' => $original->nominal,
                    'tanggal' => $original->tanggal->toDateString(),
                    'keterangan' => 'Koreksi transaksi #'.$original->id.': '.$data['keterangan'],
                    'koreksi_dari_id' => $original->id,
                ]);
            });
        } catch (QueryException $exception) {
            if (! str_contains($exception->getMessage(), 'koreksi_dari_id')) {
                throw $exception;
            }

            throw ValidationException::withMessages(['keterangan' => 'Transaksi ini sudah dikoreksi. Perbaiki dengan memasukkan ulang transaksi yang benar sebagai transaksi baru.']);
        }
    }

    public function updateNote(SimpananTransaksi $transaction, ?string $note): SimpananTransaksi
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
        $data = Validator::make(['keterangan' => $note], ['keterangan' => ['nullable', 'string', 'max:2000']])->validate();

        return DB::transaction(function () use ($transaction, $data): SimpananTransaksi {
            $transaction = SimpananTransaksi::query()->lockForUpdate()->findOrFail($transaction->getKey());
            $transaction->update(['keterangan' => $data['keterangan']]);

            return $transaction;
        });
    }

    private function persist(array $data): SimpananTransaksi
    {
        return DB::transaction(function () use ($data): SimpananTransaksi {
            $member = Anggota::query()->lockForUpdate()->findOrFail($data['anggota_id']);
            $balance = (int) $member->simpananTransaksis()->where('jenis', $data['jenis'])->selectRaw("COALESCE(SUM(CASE WHEN tipe = 'setor' THEN CAST(nominal AS SIGNED) ELSE -CAST(nominal AS SIGNED) END),0) AS saldo")->value('saldo');
            if ($data['tipe'] === 'tarik' && $data['nominal'] > $balance) {
                throw ValidationException::withMessages(['nominal' => 'Jumlah penarikan melebihi saldo jenis simpanan ini.']);
            }

            $transaction = SimpananTransaksi::create($data + ['sumber' => 'manual']);
            $type = $transaction->koreksi_dari_id === null ? 'savings.dicatat' : 'savings.dikoreksi';
            event(new MemberDataChanged($member->id, $type, $transaction->id));

            return $transaction;
        });
    }
}
