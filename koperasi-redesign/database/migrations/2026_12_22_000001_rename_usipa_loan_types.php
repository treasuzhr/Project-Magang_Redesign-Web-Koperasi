<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('pinjaman_jenis')->where('kode', 'usipa')->update(['nama' => 'USIPA']);
            DB::table('pinjaman_jenis')->where('kode', 'usipa_khusus')->update(['nama' => 'USIPASUS']);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::table('pinjaman_jenis')->where('kode', 'usipa')->update(['nama' => 'Unit Simpan Pinjam']);
            DB::table('pinjaman_jenis')->where('kode', 'usipa_khusus')->update(['nama' => 'USP Khusus']);
        });
    }
};
