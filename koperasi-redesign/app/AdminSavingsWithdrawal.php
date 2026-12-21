<?php

namespace App;

use App\Events\MemberDataChanged;
use App\Models\Anggota;
use App\Models\PengajuanTarikSimpanan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AdminSavingsWithdrawal
{
    private function authorize(): void
    {
        abort_unless(auth()->user()?->isSavingsUnitHead(), 403);
    }

    private function requirePending(PengajuanTarikSimpanan $application): void
    {
        if ($application->status !== 'menunggu') {
            throw ValidationException::withMessages(['status' => 'Pengajuan ini sudah diproses.']);
        }
    }

    public function approve(PengajuanTarikSimpanan $record, ?string $note = null): PengajuanTarikSimpanan
    {
        $this->authorize();
        $data = Validator::make(['catatan_admin' => $note], [
            'catatan_admin' => ['nullable', 'string', 'max:2000'],
        ], [
            'catatan_admin.max' => 'Catatan maksimal 2000 karakter.',
        ])->validate();
        $note = isset($data['catatan_admin']) ? trim($data['catatan_admin']) : null;
        $note = $note === '' ? null : $note;

        DB::transaction(function () use ($record, $note): void {
            $application = PengajuanTarikSimpanan::query()->lockForUpdate()->findOrFail($record->id);
            $this->requirePending($application);

            $member = Anggota::query()->lockForUpdate()->findOrFail($application->anggota_id);
            // TODO: konfirmasi aturan koperasi untuk minimal penarikan, batas per periode, dan saldo minimum tersisa.
            $balance = $member->saldoSimpanan($application->jenis);
            if ($application->nominal > $balance) {
                $source = PengajuanTarikSimpanan::SOURCES[$application->jenis];
                throw ValidationException::withMessages([
                    'status' => 'Saldo '.strtolower($source).' saat ini Rp '.number_format($balance, 0, ',', '.').'; saldo tidak mencukupi untuk menyetujui pengajuan ini.',
                ]);
            }

            if ($application->transaksiSimpanan()->exists()) {
                throw ValidationException::withMessages(['status' => 'Transaksi untuk pengajuan ini sudah tercatat.']);
            }

            $member->simpananTransaksis()->create([
                'pengajuan_tarik_simpanan_id' => $application->id,
                'jenis' => $application->jenis,
                'tipe' => 'tarik',
                'nominal' => $application->nominal,
                'tanggal' => today()->toDateString(),
                'sumber' => 'manual',
                'keterangan' => 'Pengajuan tarik #'.$application->id,
            ]);

            $application->update([
                'status' => 'disetujui',
                'catatan_admin' => $note,
                'diproses_oleh' => auth()->id(),
                'diproses_pada' => now(),
            ]);
            event(new MemberDataChanged($application->anggota_id, 'withdrawal.disetujui', $application->id));
        }, 3);

        return $record->refresh();
    }

    public function reject(PengajuanTarikSimpanan $record, string $note): PengajuanTarikSimpanan
    {
        $this->authorize();
        $data = Validator::make(['catatan_admin' => trim($note)], [
            'catatan_admin' => ['required', 'string', 'max:500'],
        ], [
            'catatan_admin.required' => 'Alasan penolakan wajib diisi.',
            'catatan_admin.max' => 'Alasan penolakan maksimal 500 karakter.',
        ])->validate();

        DB::transaction(function () use ($record, $data): void {
            $application = PengajuanTarikSimpanan::query()->lockForUpdate()->findOrFail($record->id);
            $this->requirePending($application);
            $application->update([
                'status' => 'ditolak',
                'catatan_admin' => $data['catatan_admin'],
                'diproses_oleh' => auth()->id(),
                'diproses_pada' => now(),
            ]);
            event(new MemberDataChanged($application->anggota_id, 'withdrawal.ditolak', $application->id));
        }, 3);

        return $record->refresh();
    }
}
