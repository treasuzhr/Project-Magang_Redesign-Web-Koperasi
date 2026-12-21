<?php

namespace App;

use App\Events\MemberDataChanged;
use App\Models\Pinjaman;
use App\Models\PinjamanJenis;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AdminLoans
{
    public function __construct(private LoanSimulator $simulator) {}

    private function requireStatus(Pinjaman $loan, string $expected): void
    {
        if ($loan->status !== $expected) {
            throw ValidationException::withMessages(['status' => 'Status pinjaman sudah berubah atau transisi tidak diizinkan.']);
        }
    }

    public function verify(Pinjaman $record): Pinjaman
    {
        $actor = auth()->user();
        abort_unless($actor?->role === 'juru_bayar', 403);

        DB::transaction(function () use ($record, $actor): void {
            $loan = Pinjaman::query()->lockForUpdate()->findOrFail($record->id);
            $this->requireReviewStage($loan, $actor);
            $loan->forceFill(['diperiksa_oleh' => $actor->id, 'diperiksa_pada' => now()])->save();
        });

        return $record->refresh();
    }

    public function approve(Pinjaman $record): Pinjaman
    {
        $actor = auth()->user();
        abort_unless(in_array($actor?->role, ['kepala_unit', 'ketua_primkop'], true), 403);

        DB::transaction(function () use ($record, $actor): void {
            $loan = Pinjaman::query()->lockForUpdate()->findOrFail($record->id);
            $this->requireReviewStage($loan, $actor);

            $byUnit = $actor->role === 'kepala_unit';
            $fields = $byUnit
                ? ['disetujui_unit_oleh' => $actor->id, 'disetujui_unit_pada' => now()]
                : ['disetujui_ketua_oleh' => $actor->id, 'disetujui_ketua_pada' => now()];
            $final = ! $byUnit || $loan->jenis->kode !== PinjamanJenis::USP_KHUSUS;
            if ($final) {
                $fields += ['status' => 'disetujui', 'tanggal_disetujui' => today()];
            }
            $loan->forceFill($fields)->save();
            if ($final) {
                event(new MemberDataChanged($loan->anggota_id, 'loan.disetujui', $loan->id));
            }
        });

        return $record->refresh();
    }

    private function requireReviewStage(Pinjaman $loan, User $actor): void
    {
        abort_unless(LoanWorkflow::canView($loan, $actor), 403);
        if (LoanWorkflow::stage($loan) !== $actor->role) {
            throw ValidationException::withMessages(['status' => 'Pengajuan belum tersedia pada tahap petugas ini.']);
        }
    }

    public function reject(Pinjaman $record, string $note): Pinjaman
    {
        $actor = auth()->user();
        abort_unless($actor?->isLoanOfficer(), 403);
        $data = Validator::make(['catatan_admin' => trim($note)], ['catatan_admin' => ['required', 'string', 'max:10000']], [
            'catatan_admin.required' => 'Catatan penolakan wajib diisi.',
            'catatan_admin.max' => 'Catatan maksimal 10000 karakter.',
        ])->validate();
        DB::transaction(function () use ($record, $data, $actor): void {
            $loan = Pinjaman::query()->lockForUpdate()->findOrFail($record->id);
            $this->requireStatus($loan, 'diajukan');
            $this->requireReviewStage($loan, $actor);
            $loan->forceFill(['status' => 'ditolak', 'catatan_admin' => $data['catatan_admin'], 'ditolak_oleh' => $actor->id])->save();
            event(new MemberDataChanged($loan->anggota_id, 'loan.ditolak', $loan->id));
        });

        return $record->refresh();
    }

    public function disburse(Pinjaman $record, ?string $disbursementDate = null): Pinjaman
    {
        $actor = auth()->user();
        abort_unless(LoanWorkflow::canRecordDisbursement($record, $actor), 403);
        $today = CarbonImmutable::today('Asia/Jakarta')->toDateString();
        $data = Validator::make(['tanggal_pencairan' => $disbursementDate ?? $today], [
            'tanggal_pencairan' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
        ], [
            'tanggal_pencairan.date_format' => 'Tanggal pencairan tidak valid.',
            'tanggal_pencairan.before_or_equal' => 'Tanggal pencairan tidak boleh lebih dari hari ini.',
        ])->validate();

        DB::transaction(function () use ($record, $data, $actor): void {
            $loan = Pinjaman::query()->lockForUpdate()->findOrFail($record->id);
            abort_unless(LoanWorkflow::canRecordDisbursement($loan, $actor), 403);
            $this->requireStatus($loan, 'disetujui');
            $disbursedAt = CarbonImmutable::parse($data['tanggal_pencairan']);
            if ($loan->tanggal_disetujui?->gt($disbursedAt)) {
                throw ValidationException::withMessages(['tanggal_pencairan' => 'Tanggal pencairan tidak boleh lebih awal dari persetujuan pinjaman.']);
            }

            if ($loan->angsurans()->exists()) {
                throw ValidationException::withMessages(['status' => 'Jadwal angsuran sudah tersedia.']);
            }
            $loan->tanggal_pencairan = $disbursedAt;
            $schedule = $this->simulator->schedule($loan->jumlah, $loan->tenor_bulan, $loan->bunga_persen_per_bulan, $disbursedAt);
            $loan->angsurans()->createMany($schedule);
            $loan->status = 'berjalan';
            $loan->save();
            event(new MemberDataChanged($loan->anggota_id, 'loan.berjalan', $loan->id));
        });

        return $record->refresh();
    }

    /** @param array<int, int|string> $ids */
    public function markPaid(Pinjaman $record, array $ids, string $paidDate): Pinjaman
    {
        $actor = auth()->user();
        abort_unless(LoanWorkflow::canRecordPayment($actor), 403);
        $data = Validator::make(['ids' => $ids, 'tanggal_bayar' => $paidDate], [
            'ids' => ['required', 'array', 'min:1'], 'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'tanggal_bayar' => ['required', 'date_format:Y-m-d'],
        ], ['tanggal_bayar.date_format' => 'Tanggal bayar tidak valid.', 'ids.required' => 'Pilih angsuran yang akan dilunasi.'])->validate();
        DB::transaction(function () use ($record, $data, $actor): void {
            $loan = Pinjaman::query()->lockForUpdate()->findOrFail($record->id);
            $this->requireStatus($loan, 'berjalan');
            $installments = $loan->angsurans()->whereKey($data['ids'])->lockForUpdate()->get();
            if ($installments->count() !== count($data['ids']) || $installments->contains('status', 'lunas')) {
                throw ValidationException::withMessages(['ids' => 'Angsuran tidak sesuai pinjaman atau sudah lunas.']);
            }
            $loan->angsurans()->whereKey($data['ids'])->update([
                'status' => 'lunas', 'tanggal_bayar' => $data['tanggal_bayar'], 'dicatat_oleh' => $actor->id,
            ]);
            if ($loan->angsurans()->count() === $loan->tenor_bulan && ! $loan->angsurans()->where('status', '!=', 'lunas')->exists()) {
                $loan->update(['status' => 'lunas']);
            }

            $type = $loan->status === 'lunas' ? 'loan.lunas' : 'loan.angsuran-dibayar';
            event(new MemberDataChanged($loan->anggota_id, $type, $loan->id));
        });

        return $record->refresh();
    }
}
