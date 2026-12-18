<?php

namespace App;

use App\Models\ShuPeriode;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminShu
{
    public function canDeleteDraft(ShuPeriode $period): bool
    {
        return auth()->user()?->role === 'admin'
            && $period->status === 'draft'
            && $period->ditetapkan_at === null;
    }

    public function deleteDraft(ShuPeriode $period): void
    {
        abort_unless($this->canDeleteDraft($period), 403);

        DB::transaction(function () use ($period): void {
            $record = ShuPeriode::query()->lockForUpdate()->findOrFail($period->id);
            abort_unless($this->canDeleteDraft($record), 403);

            $record->shuAnggotas()->delete();
            $record->komponens()->delete();

            if (! $record->delete()) {
                throw ValidationException::withMessages(['periode' => 'Periode SHU gagal dihapus.']);
            }
        });
    }

    public function establish(ShuPeriode $period): ShuPeriode
    {
        abort_unless(auth()->user()?->role === 'admin', 403);

        return DB::transaction(function () use ($period): ShuPeriode {
            $record = ShuPeriode::query()->lockForUpdate()->findOrFail($period->id);
            if ($record->status !== 'draft' || $record->shu_bersih === null || ! $record->shuAnggotas()->exists()) {
                throw ValidationException::withMessages(['periode' => 'Hanya periode draf dengan hasil SHU per anggota yang dapat ditetapkan.']);
            }

            $total = BigInteger::zero();
            foreach ($record->shuAnggotas()->pluck('shu') as $amount) {
                $total = $total->plus((string) $amount);
            }
            if ($total->isNegative() || $total->isGreaterThan(PHP_INT_MAX) || $record->shu_bersih !== $total->toInt()) {
                throw ValidationException::withMessages(['periode' => 'Total hasil berubah. Periksa kembali data SHU sebelum menetapkan.']);
            }

            $record->update(['status' => 'ditetapkan', 'ditetapkan_at' => now()]);

            return $record->refresh();
        });
    }
}
