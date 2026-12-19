<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('unit_pinjaman_id')->nullable()->constrained('pinjaman_jenis')->nullOnDelete();
        });

        Schema::table('pinjamans', function (Blueprint $table): void {
            $table->foreignId('diperiksa_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diperiksa_pada')->nullable();
            $table->foreignId('disetujui_unit_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disetujui_unit_pada')->nullable();
            $table->foreignId('disetujui_ketua_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disetujui_ketua_pada')->nullable();
            $table->foreignId('ditolak_oleh')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('angsurans', function (Blueprint $table): void {
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('angsurans', fn (Blueprint $table) => $table->dropConstrainedForeignId('dicatat_oleh'));
        Schema::table('pinjamans', function (Blueprint $table): void {
            foreach (['diperiksa_oleh', 'disetujui_unit_oleh', 'disetujui_ketua_oleh', 'ditolak_oleh'] as $column) {
                $table->dropConstrainedForeignId($column);
            }
            $table->dropColumn(['diperiksa_pada', 'disetujui_unit_pada', 'disetujui_ketua_pada']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('unit_pinjaman_id'));
    }
};
