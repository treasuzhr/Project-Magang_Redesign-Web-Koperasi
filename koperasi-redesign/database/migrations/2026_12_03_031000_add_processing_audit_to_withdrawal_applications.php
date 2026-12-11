<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuan_tarik_simpanans', function (Blueprint $table) {
            $table->foreignId('diproses_oleh')->nullable()->after('catatan_admin')->constrained('users')->restrictOnDelete();
            $table->timestamp('diproses_pada')->nullable()->after('diproses_oleh');
        });

        Schema::table('simpanan_transaksis', function (Blueprint $table) {
            $table->foreignId('pengajuan_tarik_simpanan_id')
                ->nullable()
                ->after('anggota_id')
                ->unique('simpanan_transaksis_withdrawal_application_unique')
                ->constrained('pengajuan_tarik_simpanans')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('simpanan_transaksis', function (Blueprint $table) {
            $table->dropForeign(['pengajuan_tarik_simpanan_id']);
            $table->dropUnique('simpanan_transaksis_withdrawal_application_unique');
            $table->dropColumn('pengajuan_tarik_simpanan_id');
        });

        Schema::table('pengajuan_tarik_simpanans', function (Blueprint $table) {
            $table->dropForeign(['diproses_oleh']);
            $table->dropColumn(['diproses_oleh', 'diproses_pada']);
        });
    }
};
