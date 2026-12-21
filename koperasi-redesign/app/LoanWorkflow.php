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

        if ($loan->diperiksa_pada === null) {
            return 'juru_bayar';
        }

        return $loan->disetujui_unit_pada === null ? 'kepala_unit' : 'ketua_primkop';
    }

    public static function canAct(Pinjaman $loan, ?User $user, string $role): bool
    {
        return $user?->role === $role && self::canView($loan, $user) && self::stage($loan) === $role;
    }

    public static function canReject(Pinjaman $loan, ?User $user): bool
    {
        return self::canView($loan, $user) && self::stage($loan) === $user?->role;
    }

    public static function canRecordDisbursement(Pinjaman $loan, ?User $user): bool
    {
        return $user?->role === 'kepala_unit' && self::canView($loan, $user);
    }

    public static function label(Pinjaman $loan): string
    {
        return match (self::stage($loan)) {
            'juru_bayar' => 'Menunggu Juru Bayar',
            'kepala_unit' => 'Menunggu Kepala Unit',
            'ketua_primkop' => 'Menunggu Ketua Primkop',
            default => ucfirst($loan->status),
        };
    }

    public static function canRecordPayment(?User $user): bool
    {
        return $user?->role === 'juru_bayar' && $user->isLoanOfficer();
    }
}
