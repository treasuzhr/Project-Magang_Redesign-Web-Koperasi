<?php

use App\AdminLoanOfficerAccounts;
use App\Models\PinjamanJenis;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('pinjaman:buat-petugas', function (): int {
    if (! $this->input->isInteractive()) {
        $this->error('Jalankan perintah ini secara interaktif.');

        return 1;
    }
    $roleOptions = array_combine(User::LOAN_OFFICER_ROLES, User::LOAN_OFFICER_ROLES)
        + ['Admin Toko' => 'admin_market'];
    $role = $roleOptions[$this->choice('Peran petugas', array_keys($roleOptions))];
    $unit = null;
    if ($role === 'kepala_unit') {
        $code = $this->choice('Unit pinjaman', PinjamanJenis::KODE);
        $unit = PinjamanJenis::where('kode', $code)->value('id');
        if ($unit === null) {
            $this->error('Unit pinjaman belum tersedia.');

            return 1;
        }
    }
    $input = [
        'name' => trim((string) $this->ask('Nama petugas')),
        'nip' => trim((string) $this->ask('Username petugas')),
        'role' => $role,
        'unit_pinjaman_id' => $unit,
    ];
    $password = $this->secret('Kata sandi sementara (minimal '.AdminLoanOfficerAccounts::PASSWORD_MIN_LENGTH.' karakter)');

    try {
        app(AdminLoanOfficerAccounts::class)->provisionFromConsole($input + [
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    } catch (ValidationException $exception) {
        foreach ($exception->validator->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }

    $this->info('Akun petugas pinjaman dibuat.');

    return 0;
})->purpose('Buat akun petugas pinjaman');
