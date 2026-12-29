<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['nip', 'name', 'email', 'password', 'role', 'must_change_password', 'unit_pinjaman_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin' && $this->hasStaffAccess();
    }

    public const LOAN_OFFICER_ROLES = ['juru_bayar', 'kepala_unit', 'ketua_primkop'];

    public const STAFF_ACCOUNT_ROLES = [...self::LOAN_OFFICER_ROLES, 'admin_market'];

    public const STAFF_ROLE_LABELS = [
        'juru_bayar' => 'Juru Bayar',
        'admin_market' => 'Admin Toko',
        'kepala_unit' => 'Kepala Unit',
        'ketua_primkop' => 'Ketua Primkop',
    ];

    public const ROLES = ['anggota', 'admin', ...self::STAFF_ACCOUNT_ROLES];

    public function isMarketAdmin(): bool
    {
        return $this->role === 'admin_market' && $this->loan_officer_disabled_at === null;
    }

    public function isStoreUnitHead(): bool
    {
        return $this->role === 'kepala_unit' && $this->isLoanOfficer() && $this->loanUnit?->kode === 'toko';
    }

    public function isLoanOfficer(): bool
    {
        return in_array($this->role, self::LOAN_OFFICER_ROLES, true)
            && $this->loan_officer_disabled_at === null
            && ($this->role !== 'kepala_unit' || $this->unit_pinjaman_id !== null);
    }

    public function hasStaffAccess(): bool
    {
        return $this->role === 'admin' || $this->isLoanOfficer() || $this->isMarketAdmin();
    }

    public function isSavingsUnitHead(): bool
    {
        return $this->role === 'kepala_unit' && $this->isLoanOfficer() && $this->loanUnit?->kode === 'usipa';
    }

    public function anggota(): HasOne
    {
        return $this->hasOne(Anggota::class);
    }

    public function loanUnit(): BelongsTo
    {
        return $this->belongsTo(PinjamanJenis::class, 'unit_pinjaman_id');
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'loan_officer_disabled_at' => 'datetime',
        ];
    }
}
