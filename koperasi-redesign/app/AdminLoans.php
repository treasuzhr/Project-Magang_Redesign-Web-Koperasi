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
        $today = CarbonImmutable::today(config('filament.admin_timezone'))->toDateString();
        $data = Validator::make(['tanggal_pencairan' => $disbursementDate ?? $today], [
            'tanggal_pencairan' => ['bail', 'required', 'date_format:Y-m-d'],
        ], [
            'tanggal_pencairan.date_format' => 'Tanggal pencairan tidak valid.',
        ])->validate();

        DB::transaction(function () use ($record, $data, $actor): void {
            $loan = Pinjaman::query()->lockForUpdate()->findOrFail($record->id);
            abort_unless(LoanWorkflow::canRecordDisbursement($loan, $actor), 403);
            $this->requireStatus($loan, 'disetujui');
            $disbursedAt = CarbonImmutable::parse($data['tanggal_pencairan'], config('filament.admin_timezone'));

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
        'biasa' => 'Angsuran bulanan',
        'lunas_sekaligus' => 'Pelunasan sekaligus',
        'tenor_maju' => 'Angsuran + tambahan pokok',
    ];

    public function paymentBalance(Pinjaman $loan): int
    {
        abort_unless(LoanWorkflow::canRecordPayment($loan, auth()->user()), 403);

        return $this->remainingPrincipal($loan, (int) $loan->angsurans()->where('status', 'lunas')->sum('pokok'));
    }

    /** @return array<string, mixed> */
    public function previewPayment(Pinjaman $loan, int $installmentId, string $paidDate, string $paymentType, mixed $extraPrincipal = null, bool $allowZeroExtra = false): array
    {
        abort_unless(LoanWorkflow::canRecordPayment($loan, auth()->user()), 403);
        $zeroExtraPreview = $allowZeroExtra && $paymentType === 'tenor_maju' && in_array($extraPrincipal, [0, '0'], true);
        $data = $this->validatePayment([$installmentId], $paidDate, $paymentType, $zeroExtraPreview ? 1 : $extraPrincipal);
        if ($zeroExtraPreview) {
            $data['pokok_tambahan'] = 0;
        }
        $schedule = $loan->angsurans()->orderBy('angsuran_ke')->get();

        return $this->paymentPlan($loan, $schedule, $data);
    }

    /** @param array<int, int|string> $ids */
    public function markPaid(Pinjaman $record, array $ids, string $paidDate, string $paymentType = 'biasa', mixed $extraPrincipal = null): Pinjaman
    {
        $actor = auth()->user();
        abort_unless(LoanWorkflow::canRecordPayment($record, $actor), 403);
        $data = $this->validatePayment($ids, $paidDate, $paymentType, $extraPrincipal);

        DB::transaction(function () use ($record, $data, $actor, $paymentType): void {
            $loan = Pinjaman::query()->lockForUpdate()->findOrFail($record->id);
            abort_unless(LoanWorkflow::canRecordPayment($loan, $actor), 403);
            $schedule = $loan->angsurans()->orderBy('angsuran_ke')->lockForUpdate()->get();
            $plan = $this->paymentPlan($loan, $schedule, $data);
            $recorded = [
                'status' => 'lunas', 'tanggal_bayar' => $data['tanggal_bayar'],
                'dicatat_oleh' => $actor->id, 'jenis_pembayaran' => $paymentType,
            ];

            if ($paymentType === 'biasa') {
                $loan->angsurans()->whereKey($data['ids'])->update($recorded);
            } else {
                $schedule->find($plan['installment_id'])->forceFill($recorded + [
                    'pokok' => $plan['principal'], 'bunga' => $plan['interest'], 'total' => $plan['total'],
                    'pokok_tambahan' => $plan['extra'],
                ])->save();

                foreach ($plan['future_principal'] as $id => $principal) {
                    $row = $schedule->find($id);
                    if ($principal === null) {
                        $row->delete();
                    } else {
                        $row->update(['pokok' => $principal, 'bunga' => $plan['scheduled_interest'], 'total' => $principal + $plan['scheduled_interest']]);
                    }
                }
            }

            if ($plan['remaining_principal'] === 0) {
                $loan->angsurans()->where('status', '!=', 'lunas')->delete();
                $loan->update(['status' => 'lunas']);
            }
            event(new MemberDataChanged($loan->anggota_id, $loan->status === 'lunas' ? 'loan.lunas' : 'loan.angsuran-dibayar', $loan->id));
        });

        return $record->refresh();
    }

    /** @param array<int, int|string> $ids */
    private function validatePayment(array $ids, string $paidDate, string $paymentType, mixed $extraPrincipal): array
    {
        $today = CarbonImmutable::today(config('filament.admin_timezone'))->toDateString();

        return Validator::make([
            'ids' => $ids, 'tanggal_bayar' => $paidDate, 'jenis_pembayaran' => $paymentType,
            'pokok_tambahan' => $extraPrincipal,
        ], [
            'ids' => ['required', 'array', 'min:1'], 'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'tanggal_bayar' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'jenis_pembayaran' => ['required', Rule::in(array_keys(self::PAYMENT_TYPES))],
            'pokok_tambahan' => [$paymentType === 'tenor_maju' ? 'required' : 'prohibited', 'nullable', 'integer', 'min:1'],
        ], [
            'pokok_tambahan.required' => 'Masukkan jumlah tambahan pokok.',
            'pokok_tambahan.integer' => 'Tambahan pokok harus berupa angka bulat.',
            'pokok_tambahan.min' => 'Tambahan pokok harus lebih dari Rp 0.',
        ])->validate();
    }

    private function remainingPrincipal(Pinjaman $loan, int $paidPrincipal): int
    {
        return max(0, $loan->jumlah - $paidPrincipal);
    }

    private function paymentPlan(Pinjaman $loan, Collection $schedule, array $data): array
    {
        $this->requireStatus($loan, 'berjalan');
        if ($loan->tanggal_pencairan !== null && $loan->tanggal_pencairan->toDateString() > $data['tanggal_bayar']) {
            throw ValidationException::withMessages(['tanggal_bayar' => 'Tanggal pembayaran tidak boleh sebelum tanggal pencairan.']);
        }
        $paid = $schedule->where('status', 'lunas');
        $pending = $schedule->where('status', '!=', 'lunas')->values();
        $selected = $pending->whereIn('id', $data['ids']);
        if ($selected->count() !== count($data['ids'])) {
            throw ValidationException::withMessages(['ids' => 'Angsuran tidak sesuai dengan pinjaman ini atau sudah terbayar.']);
        }
        if ($selected->count() !== 1 || $selected->first()->id !== $pending->first()?->id) {
            throw ValidationException::withMessages(['ids' => 'Pilih angsuran paling awal yang belum terbayar.']);
        }

        $balance = $this->remainingPrincipal($loan, (int) $paid->sum('pokok'));
        $row = $selected->first();
        $principal = (int) $selected->sum('pokok');
        $interest = (int) $selected->sum('bunga');
        $extra = (int) ($data['pokok_tambahan'] ?? 0);
        $paymentType = $data['jenis_pembayaran'];
        $maxExtra = max(0, $balance - $row->pokok);
        $futurePrincipal = [];
        $scheduledInterest = $interest;
        $remainingInstallments = $pending->count() - $selected->count();

        if ($paymentType === 'biasa') {
            if ($principal > $balance) {
                throw ValidationException::withMessages(['ids' => 'Total pokok angsuran melampaui sisa pokok.']);
            }
        } else {
            if ($balance === 0) {
                throw ValidationException::withMessages(['ids' => 'Pilih angsuran paling awal yang belum terbayar.']);
            }
            if ($paymentType === 'tenor_maju' && $extra > $maxExtra) {
                throw ValidationException::withMessages(['pokok_tambahan' => 'Tambahan pokok melebihi sisa pokok setelah pembayaran angsuran bulanan.']);
            }

            // TODO: Confirm whether cooperative policy changes flat interest after additional principal.
            $monthly = $this->simulator->calculate($loan->jumlah, $loan->tenor_bulan, $loan->bunga_persen_per_bulan);
            $month = substr($data['tanggal_bayar'], 0, 7);
            $monthAlreadyPaid = $paid->contains(fn ($item): bool => $item->jatuh_tempo->format('Y-m') === $month && $item->bunga > 0);
            $principal = $paymentType === 'lunas_sekaligus' ? $balance : $row->pokok + $extra;
            $scheduledInterest = $monthly['interest'];
            $interest = $monthAlreadyPaid ? 0 : $scheduledInterest;
            $futurePrincipal = $this->planRemainingSchedule($loan, $pending->slice(1)->values(), $balance - $principal);
            $remainingInstallments = count(array_filter($futurePrincipal, fn (?int $amount): bool => $amount !== null));
        }

        return [
            'installment_id' => $row->id,
            'installment_number' => $row->angsuran_ke,
            'term' => $loan->tenor_bulan,
            'principal' => $principal,
            'interest' => $interest,
            'scheduled_interest' => $scheduledInterest,
            'extra' => $extra,
            'total' => $principal + $interest,
            'monthly_total' => $principal - $extra + $interest,
            'max_extra' => $maxExtra,
            'remaining_principal' => $balance - $principal,
            'remaining_installments' => $balance === $principal ? 0 : $remainingInstallments,
            'future_principal' => $futurePrincipal,
        ];
    }

    /** @return array<int, int|null> Principal by installment id, or null if removed. */
    private function planRemainingSchedule(Pinjaman $loan, Collection $pending, int $balance): array
    {
        $regular = max(1, intdiv($loan->jumlah, $loan->tenor_bulan));
        $amounts = [];
        foreach ($pending as $index => $row) {
            $principal = $index === $pending->count() - 1 ? $balance : min($regular, $balance);
            $amounts[$row->id] = $principal > 0 ? $principal : null;
            $balance -= $principal;
        }

        return $amounts;
    }
}
