<?php

namespace App;

use App\Models\Anggota;
use App\Models\User;
use App\Rules\PasswordConfirmationMatches;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AdminMemberAccounts
{
    private function validate(array $data, ?Anggota $member = null): array
    {
        return Validator::make($data, [
            'nip' => ['required', 'string', 'max:255', Rule::unique('users', 'nip')->ignore($member?->user_id)],
            'nama' => ['required', 'string', 'max:255'],
            'nomor_anggota' => ['required', 'string', 'max:255', Rule::unique('anggotas', 'nomor_anggota')->ignore($member?->id)],
            'pangkat_golongan' => ['nullable', 'string', 'max:255'],
            'tanggal_masuk' => ['required', 'date'], 'tanggal_keluar' => ['nullable', 'date', 'after_or_equal:tanggal_masuk'],
            'status' => ['required', Rule::in(Anggota::STATUSES)],
            ...($member === null ? ['password' => ['required', 'string', 'min:8', 'max:1024']] : []),
        ], [
            'nip.required' => 'Username wajib diisi.', 'nip.unique' => 'Username sudah digunakan.',
            'nama.required' => 'Nama wajib diisi.',
            'nomor_anggota.required' => 'Nomor anggota wajib diisi.', 'nomor_anggota.unique' => 'Nomor anggota sudah digunakan.',
            'tanggal_masuk.required' => 'Tanggal masuk wajib diisi.', 'tanggal_masuk.date' => 'Tanggal masuk tidak valid.',
            'tanggal_keluar.date' => 'Tanggal keluar tidak valid.', 'tanggal_keluar.after_or_equal' => 'Tanggal keluar tidak boleh sebelum tanggal masuk.',
            'status.in' => 'Status anggota tidak valid.', 'password.required' => 'Password awal wajib diisi.',
            'password.min' => 'Password awal minimal 8 karakter.',
        ])->validate();
    }

    public function create(array $input): Anggota
    {
        $data = $this->validate($input);

        return DB::transaction(function () use ($data): Anggota {
            $user = User::create(['nip' => $data['nip'], 'name' => $data['nama'], 'password' => $data['password'], 'role' => 'anggota', 'must_change_password' => true]);

            return $user->anggota()->create(Arr::except($data, ['nip', 'password']));
        });
    }

    public function update(Anggota $member, array $input): Anggota
    {
        abort_unless($member->user->role === 'anggota', 403);
        $data = $this->validate($input, $member);

        return DB::transaction(function () use ($member, $data): Anggota {
            $member->user->update(['nip' => $data['nip'], 'name' => $data['nama']]);
            $member->update(Arr::except($data, ['nip', 'password']));

            return $member->refresh();
        });
    }

    public static function resetPasswordRules(): array
    {
        return [
            'password' => ['required', 'string', 'min:8', 'max:1024', 'regex:/^(?=.*[a-z])(?=.*[0-9]).+$/i'],
            'password_confirmation' => ['required', 'string', new PasswordConfirmationMatches],
        ];
    }

    public static function resetPasswordMessages(): array
    {
        return [
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.string' => 'Kata sandi baru tidak valid.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.max' => 'Kata sandi baru terlalu panjang.',
            'password.regex' => 'Kata sandi harus mengandung huruf dan angka.',
            'password_confirmation.required' => 'Konfirmasi kata sandi wajib diisi.',
            'password_confirmation.string' => 'Konfirmasi kata sandi tidak valid.',
        ];
    }

    public function resetPassword(Anggota $member, array $input): void
    {
        abort_unless($member->user->role === 'anggota', 403);
        $data = Validator::make($input, static::resetPasswordRules(), static::resetPasswordMessages())->validate();
        $user = $member->user;
        $user->forceFill(['password' => Hash::make($data['password']), 'must_change_password' => true])->save();
        app(AuthenticatedSessions::class)->rotateRememberToken($user);
        app(AuthenticatedSessions::class)->invalidateOtherSessions($user);
    }
}
