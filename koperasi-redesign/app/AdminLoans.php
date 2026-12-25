<?php

namespace App;

use App\Events\AdminQueueCreated;
use App\Events\MemberDataChanged;
use App\Models\Pinjaman;
use App\Models\PinjamanJenis;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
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

    public function checkDocuments(Pinjaman $record): Pinjaman
    {
        return $this->advance($record, 'kepala_unit');
    }

    public function verify(Pinjaman $record): Pinjaman
    {
        return $this->advance($record, 'juru_bayar');
    }

    public function approve(Pinjaman $record): Pinjaman
    {
        return $this->advance($record, 'ketua_primkop');
    }

    private function advance(Pinjaman $record, string $role): Pinjaman
    {
        $actor = auth()->user();
        abort_unless($actor?->role === $role, 403);

        DB::transaction(function () use ($record, $actor, $role): void {
            $loan = Pinjaman::query()->lockForUpdate()->findOrFail($record->id);
            $this->requireReviewStage($loan, $actor);
            $fields = match ($role) {
                'kepala_unit' => ['berkas_diperiksa_oleh' => $actor->id, 'berkas_diperiksa_pada' => now()],
                'juru_bayar' => ['diperiksa_oleh' => $actor->id, 'diperiksa_pada' => now()],
                'ketua_primkop' => ['disetujui_ketua_oleh' => $actor->id, 'disetujui_ketua_pada' => now()],
            };
            $payrollPassed = $role === 'juru_bayar' || $loan->diperiksa_pada !== null;
            if ($role === 'ketua_primkop' || ($payrollPassed && $loan->jenis->kode !== PinjamanJenis::USP_KHUSUS)) {
                $fields += ['status' => 'disetujui', 'tanggal_disetujui' => today(config('filament.admin_timezone'))];
            }
            $loan->forceFill($fields)->save();
            $notice = match ($loan->status === 'disetujui' ? null : LoanWorkflow::stage($loan)) {
                'juru_bayar' => 'loan.berkas-lengkap',
                'ketua_primkop' => 'loan.menunggu-ketua',
                default => 'loan.disetujui',
            };
            $this->notifyWorkflow($loan, $notice, $role);
        });

        return $record->refresh();
    }

    private function notifyWorkflow(Pinjaman $loan, string $notice, string $previousRole): void
    {
        event(new MemberDataChanged($loan->anggota_id, $notice, $loan->id));
        event(new AdminQueueCreated('loans', $loan->id, (int) $loan->pinjaman_jenis_id, LoanWorkflow::stage($loan) ?? 'kepala_unit', updated: true, previousLoanRole: $previousRole));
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
        $max = $actor->role === 'kepala_unit' ? 10000 : 1000;
        $data = Validator::make(['catatan_admin' => trim($note)], ['catatan_admin' => ['required', 'string', 'max:'.$max]], [
            'catatan_admin.required' => 'Catatan penolakan wajib diisi.',
            'catatan_admin.max' => 'Catatan maksimal :max karakter.',
        ])->validate();
        DB::transaction(function () use ($record, $data, $actor): void {
            $loan = Pinjaman::query()->lockForUpdate()->findOrFail($record->id);
            abort_unless(LoanWorkflow::canView($loan, $actor), 403);
            if ($loan->status !== Pinjaman::PENDING_REJECTION || $actor->role !== 'kepala_unit') {
                $this->requireReviewStage($loan, $actor);
            }
            if ($actor->role !== 'kepala_unit') {
                $loan->forceFill([
                    'status' => Pinjaman::PENDING_REJECTION,
                    'rejected_by' => $actor->role,
                    'rejection_requested_by' => $actor->id,
                    'rejection_note' => $data['catatan_admin'],
                ])->save();
                $this->notifyWorkflow($loan, 'loan.menunggu-penolakan', $actor->role);

                return;
            }

            $loan->forceFill([
                'status' => 'ditolak',
                'rejected_by' => $loan->rejected_by ?? 'kepala_unit',
                'rejection_reason' => $data['catatan_admin'],
                'catatan_admin' => $data['catatan_admin'],
                'ditolak_oleh' => $actor->id,
            ])->save();
            $this->notifyWorkflow($loan, 'loan.ditolak', $actor->role);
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

            $schedule = $this->simulator->schedule($loan->jumlah, $loan->tenor_bulan, $loan->bunga_persen_per_bulan, $disbursedAt);
            $this->recordDisbursementSchedule($loan, $schedule);
            $loan->tanggal_pencairan = $disbursedAt;
            $loan->status = 'berjalan';
            $loan->save();
            $this->notifyWorkflow($loan, 'loan.berjalan', $actor->role);
        });

        return $record->refresh();
    }

    /** @param array<int, array<string, int|string|null>> $schedule */
    private function recordDisbursementSchedule(Pinjaman $loan, array $schedule): void
    {
        $existing = $loan->angsurans()->orderBy('angsuran_ke')->lockForUpdate()->get();
        if ($existing->isEmpty()) {
            $loan->angsurans()->createMany($schedule);

            return;
        }

        // Older demo data could contain a full unpaid placeholder before disbursement.
        if ($loan->tanggal_pencairan !== null || $existing->count() !== count($schedule)
            || $existing->contains(fn ($row, $index): bool => $row->status !== 'belum' || $row->tanggal_bayar !== null
                || $row->dicatat_oleh !== null || $row->jenis_pembayaran !== null || $row->angsuran_ke !== $schedule[$index]['angsuran_ke'])) {
            throw ValidationException::withMessages(['status' => 'Jadwal angsuran sudah tersedia.']);
        }
        foreach ($existing as $index => $row) {
            $row->update($schedule[$index]);
        }
    }

    public const PAYMENT_TYPES = [
        'biasa' => 'Angsuran dan jasa biasa',
        'lunas_sekaligus' => 'Bayar lunas sekaligus',
        'tenor_maju' => 'Cicil / tenor maju',
    ];

    /** @param array<int, int|string> $ids */
    public function markPaid(Pinjaman $record, array $ids, string $paidDate, string $paymentType = 'biasa', mixed $extraPrincipal = null): Pinjaman
    {
        $actor = auth()->user();
        abort_unless(LoanWorkflow::canRecordPayment($record, $actor), 403);
        $today = CarbonImmutable::today(config('filament.admin_timezone'))->toDateString();
        $data = Validator::make([
            'ids' => $ids, 'tanggal_bayar' => $paidDate, 'jenis_pembayaran' => $paymentType,
            'pokok_tambahan' => $extraPrincipal,
        ], [
            'ids' => ['required', 'array', 'min:1'], 'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'tanggal_bayar' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'jenis_pembayaran' => ['required', Rule::in(array_keys(self::PAYMENT_TYPES))],
            'pokok_tambahan' => [$paymentType === 'tenor_maju' ? 'required' : 'prohibited', 'nullable', 'integer', 'min:1'],
        ])->validate();

        DB::transaction(function () use ($record, $data, $actor, $paymentType): void {
            $loan = Pinjaman::query()->lockForUpdate()->findOrFail($record->id);
            abort_unless(LoanWorkflow::canRecordPayment($loan, $actor), 403);
            $this->requireStatus($loan, 'berjalan');
            if ($loan->tanggal_pencairan !== null && $loan->tanggal_pencairan->toDateString() > $data['tanggal_bayar']) {
                throw ValidationException::withMessages(['tanggal_bayar' => 'Tanggal bayar tidak boleh sebelum pencairan.']);
            }

            $schedule = $loan->angsurans()->orderBy('angsuran_ke')->lockForUpdate()->get();
            $pending = $schedule->where('status', '!=', 'lunas')->values();
            $selected = $pending->whereIn('id', $data['ids']);
            if ($selected->count() !== count($data['ids'])) {
                throw ValidationException::withMessages(['ids' => 'Angsuran tidak sesuai pinjaman atau sudah lunas.']);
            }

            $paid = $schedule->where('status', 'lunas');
            $balance = max(0, $loan->jumlah - $paid->sum('pokok'));
            $recorded = [
                'status' => 'lunas', 'tanggal_bayar' => $data['tanggal_bayar'],
                'dicatat_oleh' => $actor->id, 'jenis_pembayaran' => $paymentType,
            ];

            if ($paymentType === 'biasa') {
                $principal = $selected->sum('pokok');
                if ($principal > $balance) {
                    throw ValidationException::withMessages(['ids' => 'Total pokok angsuran melampaui sisa pokok.']);
                }
                $loan->angsurans()->whereKey($selected->modelKeys())->update($recorded);
                $balance -= $principal;
            } else {
                $row = $pending->first();
                if ($selected->count() !== 1 || $selected->first()->id !== $row->id || $balance === 0) {
                    throw ValidationException::withMessages(['ids' => 'Pilih satu angsuran tertua yang belum lunas.']);
                }

                $monthly = $this->simulator->calculate($loan->jumlah, $loan->tenor_bulan, $loan->bunga_persen_per_bulan);
                $extra = (int) ($data['pokok_tambahan'] ?? 0);
                if ($paymentType === 'tenor_maju' && $extra > $balance - $row->pokok) {
                    throw ValidationException::withMessages(['pokok_tambahan' => 'Pokok tambahan melebihi sisa pokok setelah angsuran biasa.']);
                }
                $principal = $paymentType === 'lunas_sekaligus' ? $balance : $row->pokok + $extra;
                $month = substr($data['tanggal_bayar'], 0, 7);
                $monthAlreadyPaid = $paid->contains(fn ($item): bool => $item->jatuh_tempo->format('Y-m') === $month && $item->bunga > 0);
                $interest = $paymentType === 'lunas_sekaligus' && $monthAlreadyPaid ? 0 : $monthly['interest'];
                $row->forceFill($recorded + [
                    'pokok' => $principal, 'bunga' => $interest, 'total' => $principal + $interest,
                    'pokok_tambahan' => $extra,
                ])->save();
                $balance -= $principal;

                // TODO: Confirm whether cooperative policy changes flat interest after additional principal.
                $this->shortenSchedule($loan, $pending->slice(1), $balance, $monthly['interest']);
            }

            if ($balance === 0) {
                $loan->angsurans()->where('status', '!=', 'lunas')->delete();
                $loan->update(['status' => 'lunas']);
            }
            event(new MemberDataChanged($loan->anggota_id, $loan->status === 'lunas' ? 'loan.lunas' : 'loan.angsuran-dibayar', $loan->id));
        });

        return $record->refresh();
    }

    private function shortenSchedule(Pinjaman $loan, Collection $pending, int $balance, int $interest): void
    {
        $regular = max(1, intdiv($loan->jumlah, $loan->tenor_bulan));
        foreach ($pending->values() as $index => $row) {
            if ($balance === 0) {
                $row->delete();

                continue;
            }
            $principal = $index === $pending->count() - 1 ? $balance : min($regular, $balance);
            $row->update(['pokok' => $principal, 'bunga' => $interest, 'total' => $principal + $interest]);
            $balance -= $principal;
        }
    }
}
