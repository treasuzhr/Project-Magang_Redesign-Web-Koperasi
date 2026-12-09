<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengajuan_tarik_simpanans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('anggota_id')->constrained('anggotas')->restrictOnDelete();
            $table->unsignedBigInteger('nominal');
            $table->string('status')->default('menunggu')->index();
            $table->date('tanggal_pengajuan');
            $table->string('request_token', 64)->unique();
            $table->text('catatan_admin')->nullable();
            $table->timestamps();
            $table->index(['anggota_id', 'status', 'tanggal_pengajuan'], 'pengajuan_tarik_member_status_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajuan_tarik_simpanans');
    }
};
