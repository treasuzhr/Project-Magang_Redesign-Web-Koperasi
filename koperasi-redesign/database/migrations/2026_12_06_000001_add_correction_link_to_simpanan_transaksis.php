<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('simpanan_transaksis', function (Blueprint $table): void {
            $table->foreignId('koreksi_dari_id')->nullable()->unique()->constrained('simpanan_transaksis')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('simpanan_transaksis', function (Blueprint $table): void {
            $table->dropForeign(['koreksi_dari_id']);
            $table->dropUnique(['koreksi_dari_id']);
            $table->dropColumn('koreksi_dari_id');
        });
    }
};
