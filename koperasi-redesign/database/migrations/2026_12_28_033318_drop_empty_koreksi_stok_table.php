<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('koreksi_stok') && DB::table('koreksi_stok')->exists()) {
            throw new RuntimeException('Tabel koreksi_stok masih berisi data.');
        }

        Schema::dropIfExists('koreksi_stok');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('koreksi_stok', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produk_id')->nullable()->constrained('produks')->nullOnDelete();
            $table->string('nama_produk');
            $table->bigInteger('perubahan');
            $table->unsignedInteger('stok_sebelum');
            $table->unsignedInteger('stok_sesudah');
            $table->string('alasan');
            $table->text('catatan')->nullable();
            $table->foreignId('admin_id')->constrained('users')->restrictOnDelete();
            $table->uuid('token')->unique();
            $table->timestamps();
            $table->index(['produk_id', 'created_at']);
            $table->index('created_at');
        });
    }
};
