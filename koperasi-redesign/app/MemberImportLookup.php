<?php

namespace App;

use App\Models\Anggota;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MemberImportLookup
{
    /** @return Collection<string, Anggota> */
    public static function resolve(iterable $identifiers): Collection
    {
        $requested = collect($identifiers)->filter(fn ($value): bool => is_string($value) && $value !== '')->uniqueStrict()->values();
        $candidates = Anggota::query()->with('user')
            ->whereHas('user', fn (Builder $query) => $query->where('role', 'anggota'))
            ->where(fn (Builder $query) => $query->whereIn('nomor_anggota', $requested)
                ->orWhereHas('user', fn (Builder $user) => $user->whereIn('nip', $requested)))
            ->get()->flatMap(fn (Anggota $member): array => collect([$member->nomor_anggota, $member->user->nip])
            ->filter(fn (?string $identifier): bool => $requested->containsStrict($identifier))
            ->uniqueStrict()->map(fn (string $identifier): array => ['identifier' => $identifier, 'member' => $member])->all());

        return $candidates->groupBy('identifier')
            ->filter(fn (Collection $matches): bool => $matches->count() === 1)
            ->map(fn (Collection $matches): Anggota => $matches->first()['member']);
    }
}
