<?php

namespace App;

use App\Models\Pinjaman;
use App\Models\PinjamanJenis;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class LoanWorkflow
{
    public static function canAccess(?User $user): bool
    {
        return $user?->role === 'admin' || ($user?->isLoanOfficer() ?? false);
    }

    public static function visibleTo(Builder $query, ?User $user): Builder
    {
        if (! self::canAccess($user)) {
            return $query->whereRaw('1 = 0');
        }

        return match ($user?->role) {
            'admin', 'juru_bayar' => $query,
            'kepala_unit' => $query->where('pinjaman_jenis_id', $user->unit_pinjaman_id),
            'ketua_primkop' => $query->whereHas('jenis', fn (Builder $kind): Builder => $kind->where('kode', PinjamanJenis::USP_KHUSUS)),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public static function canView(Pinjaman $loan, ?User $user): bool
    {
        if (! self::canAccess($user)) {
            return false;
        }

        return match ($user?->role) {
            'admin', 'juru_bayar' => true,
            'kepala_unit' => (int) $user->unit_pinjaman_id === (int) $loan->pinjaman_jenis_id,
            'ketua_primkop' => $loan->jenis->kode === PinjamanJenis::USP_KHUSUS,
            default => false,
        };
    }

    public static function stage(Pinjaman $loan): ?string
    {
        if ($loan->status !== 'diajukan') {
            return null;
        }

        if ($loan->berkas_diperiksa_pada === null) {
            return 'kepala_unit';
        }

        return $loan->diperiksa_pada === null ? 'juru_bayar' : 'ketua_primkop';
    }

    public static function waitingFor(Builder $query, string $role): Builder
    {
        $query->where('status', 'diajukan');

        return match ($role) {
            'kepala_unit' => $query->whereNull('berkas_diperiksa_pada'),
            'juru_bayar' => $query->whereNotNull('berkas_diperiksa_pada')->whereNull('diperiksa_pada'),
            'ketua_primkop' => $query->whereNotNull('berkas_diperiksa_pada')->whereNotNull('diperiksa_pada'),
            default => $query,
        };
    }

    public static function canAct(Pinjaman $loan, ?User $user, string $role): bool
    {
        return $user?->role === $role && self::canView($loan, $user) && self::stage($loan) === $role;
    }

    public static function canReject(Pinjaman $loan, ?User $user): bool
    {
        return self::canView($loan, $user) && (self::stage($loan) === $user?->role
            || ($user?->role === 'kepala_unit' && $loan->status === Pinjaman::PENDING_REJECTION));
    }

    public static function canRecordDisbursement(Pinjaman $loan, ?User $user): bool
    {
        return $user?->role === 'kepala_unit' && self::canView($loan, $user);
    }

    public static function label(Pinjaman $loan): string
    {
        return match (self::stage($loan)) {
            'juru_bayar' => 'Menunggu cek gaji Juru Bayar',
            'kepala_unit' => 'Menunggu cek berkas Kanit',
            'ketua_primkop' => 'Menunggu persetujuan Ketua',
            default => match ($loan->status) {
                Pinjaman::PENDING_REJECTION => 'Menunggu konfirmasi Kanit',
                'disetujui' => 'Menunggu pencairan',
                default => ucfirst($loan->status),
            },
        };
    }

    public static function canRecordPayment(Pinjaman $loan, ?User $user): bool
    {
        return self::canRecordDisbursement($loan, $user);
    }
}
