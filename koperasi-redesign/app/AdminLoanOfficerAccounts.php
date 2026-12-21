<?php

namespace App;

use App\Models\PinjamanJenis;
use App\Models\User;
use App\Rules\PasswordConfirmationMatches;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminLoanOfficerAccounts
{
    public const PASSWORD_MIN_LENGTH = 8;

    public const REACTIVATION_PASSWORD_MIN_LENGTH = 12;

    public function __construct(private AuthenticatedSessions $sessions) {}

    public function provisionFromConsole(array $input): User
    {
        abort_unless(app()->runningInConsole(), 403);

        $data = $this->validateDetails($input) + [
            'password' => Hash::make($this->validatePassword($input, self::PASSWORD_MIN_LENGTH)),
            'must_change_password' => true,
        ];

        return $this->changeAssignment(function () use ($data): User {
            if ($data['role'] === 'ketua_primkop') {
                $this->ensureChairVacant('role');
            }

            return User::create($data);
        }, 'role');
    }

    public function update(User $record, array $input): User
    {
        return $this->changeAssignment(function () use ($record, $input): User {
            $officer = $this->lockOfficer($record);
            $data = $this->validateDetails($input, $officer);
            if ($data['role'] === 'ketua_primkop' && $officer->role !== 'ketua_primkop' && $officer->loan_officer_disabled_at === null) {
                $this->ensureChairVacant('role');
            }

            $officer->update($data);
            if ($officer->wasChanged(['role', 'unit_pinjaman_id', 'nip'])) {
                $this->endSessions($officer);
            }

            return $officer;
        }, 'role');
    }

    public function resetPassword(User $record, array $input): void
    {
        $this->setPassword($record, $input, reactivate: false);
    }

    public function reactivate(User $record, array $input): void
    {
        $this->changeAssignment(fn () => $this->setPassword($record, $input, reactivate: true), 'password');
    }

    public function disable(User $record): void
    {
        DB::transaction(function () use ($record): void {
            $officer = $this->lockOfficer($record);
            if ($officer->loan_officer_disabled_at === null) {
                $officer->forceFill(['loan_officer_disabled_at' => now()])->save();
                $this->endSessions($officer);
            }
        });
    }

    private function setPassword(User $record, array $input, bool $reactivate): void
    {
        DB::transaction(function () use ($record, $input, $reactivate): void {
            $officer = $this->lockOfficer($record);
            abort_unless(($officer->loan_officer_disabled_at !== null) === $reactivate, 403);
            if ($reactivate && $officer->role === 'ketua_primkop') {
                $this->ensureChairVacant('password');
            }

            $password = $this->validatePassword($input, $reactivate ? self::REACTIVATION_PASSWORD_MIN_LENGTH : self::PASSWORD_MIN_LENGTH);
            if (Hash::check($password, $officer->password)) {
                throw ValidationException::withMessages(['password' => 'Pilih kata sandi yang berbeda dari kata sandi sebelumnya.']);
            }

            $officer->forceFill([
                'password' => Hash::make($password),
                'must_change_password' => true,
            ]);
            if ($reactivate) {
                $officer->loan_officer_disabled_at = null;
            }

            $officer->save();
            $this->endSessions($officer);
        });
    }

    private function changeAssignment(Closure $operation, string $field): mixed
    {
        try {
            return Cache::store('database')->lock('loan-officers:assignments', 120)
                ->block(5, fn () => DB::transaction($operation));
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([$field => 'Perubahan akun lain sedang diproses. Silakan coba lagi.']);
        }
    }

    private function ensureChairVacant(string $field): void
    {
        if (User::query()->where('role', 'ketua_primkop')->whereNull('loan_officer_disabled_at')->exists()) {
            throw ValidationException::withMessages([
                $field => 'Sudah ada Ketua Primkop aktif. Nonaktifkan akun Ketua yang lama sebelum menunjuk penggantinya.',
            ]);
        }
    }

    private function lockOfficer(User $record): User
    {
        abort_unless(auth()->user()?->role === 'admin', 403);

        $officer = User::query()->lockForUpdate()->findOrFail($record->id);
        abort_unless(in_array($officer->role, User::STAFF_ACCOUNT_ROLES, true), 403);

        return $officer;
    }

    private function validateDetails(array $input, ?User $officer = null): array
    {
        foreach (['nip', 'name'] as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = trim($input[$field]);
            }
        }

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'nip' => ['required', 'string', 'max:255', Rule::unique('users', 'nip')->ignore($officer?->id)],
            'role' => ['required', Rule::in(User::STAFF_ACCOUNT_ROLES)],
            'unit_pinjaman_id' => ['exclude_unless:role,kepala_unit', 'required', 'integer',
                Rule::exists('pinjaman_jenis', 'id')->whereIn('kode', PinjamanJenis::KODE)],
        ], [
            'nip.required' => 'Username wajib diisi.',
            'nip.unique' => 'Username sudah digunakan.',
            'unit_pinjaman_id.required' => 'Pilih unit pinjaman untuk Kepala Unit.',
            'unit_pinjaman_id.exists' => 'Unit pinjaman tidak tersedia.',
        ])->validate();

        return $data + ['unit_pinjaman_id' => null];
    }

    private function validatePassword(array $input, int $minimumLength): string
    {
        $data = Validator::make($input, [
            'password' => ['bail', 'required', 'string', 'min:'.$minimumLength, function (string $attribute, string $value, Closure $fail): void {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('Kata sandi sementara melebihi 72 byte atau berisi karakter yang tidak valid.');
                }
            }],
            'password_confirmation' => ['required', 'string', new PasswordConfirmationMatches],
        ], [
            'password.min' => "Kata sandi sementara minimal {$minimumLength} karakter.",
            'password_confirmation.required' => 'Konfirmasi kata sandi wajib diisi.',
        ])->validate();

        return $data['password'];
    }

    private function endSessions(User $officer): void
    {
        $this->sessions->rotateRememberToken($officer);
        $this->sessions->invalidateOtherSessions($officer);
    }
}
