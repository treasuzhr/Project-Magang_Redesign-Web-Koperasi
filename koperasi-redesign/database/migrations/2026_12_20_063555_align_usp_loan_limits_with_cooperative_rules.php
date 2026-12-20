<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('pinjaman_jenis')->where('kode', 'usipa')->update([
                'plafon_maks' => 15_000_000,
                'tenor_maks' => 10,
            ]);
            DB::table('pinjaman_jenis')->where('kode', 'usipa_khusus')->update([
                'plafon_maks' => 100_000_000,
                'tenor_maks' => 36,
            ]);
        });
    }

    public function down(): void
    {
        // Previous configuration varied by installation and cannot be reconstructed.
    }
};
