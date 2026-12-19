<?php

use App\Models\PinjamanJenis;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('pinjaman:buat-petugas', function (): int {
    if (! $this->input->isInteractive()) {
        $this->error('Jalankan perintah ini secara interaktif.');

        return 1;
    }
    $role = $this->choice('Peran petugas', User::LOAN_OFFICER_ROLES);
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
        'nip' => trim((string) $this->ask('NIP/NRP petugas')),
        'password' => $this->secret('Kata sandi sementara'),
    ];
    $validator = Validator::make($input, [
        'name' => ['required', 'string', 'max:255'],
        'nip' => ['required', 'string', 'max:255', 'unique:users,nip'],
        'password' => ['required', 'string', 'min:12', 'max:72'],
    ]);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }

    User::create($validator->validated() + [
        'role' => $role,
        'unit_pinjaman_id' => $unit,
        'must_change_password' => true,
    ]);
    $this->info('Akun petugas pinjaman dibuat.');

    return 0;
})->purpose('Buat akun petugas pinjaman');
