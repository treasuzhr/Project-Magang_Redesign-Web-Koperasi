<?php

namespace Database\Seeders;

use App\Models\PinjamanJenis;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

class DemoStaffSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new LogicException('Akun demo hanya untuk pengembangan dan pengujian.');
        }

        $accounts = [
            'DEMO-KEPALA-TOKO' => ['Kepala Unit Toko Demo', 'kepala_unit', 'toko'],
            'DEMO-KEPALA-USIPA' => ['Kepala Unit Simpan Pinjam Anggota Demo', 'kepala_unit', 'usipa'],
            'DEMO-KEPALA-KHUSUS' => ['Kepala Unit Simpan Pinjam Khusus Demo', 'kepala_unit', 'usipa_khusus'],
            'DEMO-JURU-BAYAR' => ['Juru Bayar Demo', 'juru_bayar', null],
            'DEMO-KETUA' => ['Ketua Primkop Demo', 'ketua_primkop', null],
            'DEMO-ADMIN-TOKO' => ['Admin Toko Demo', 'admin_market', null],
        ];

        DB::transaction(function () use ($accounts): void {
            foreach ($accounts as $username => [$name, $role, $unitCode]) {
                $unit = $unitCode === null ? null : PinjamanJenis::query()->where('kode', $unitCode)->firstOrFail();
                User::firstOrCreate(['nip' => $username], [
                    'name' => $name,
                    'role' => $role,
                    'unit_pinjaman_id' => $unit?->id,
                    'password' => CooperativeDemoSeeder::PASSWORD,
                    'must_change_password' => true,
                ]);
            }
        });
    }
}
