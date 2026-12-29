<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pesanan_pengadaan', function (Blueprint $table) {
            $table->id();
            $table->string('nomor')->unique();
            $table->string('status', 16)->default('draf')->index();
            $table->foreignId('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $table->foreignId('dirilis_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('dirilis_pada')->nullable();
            $table->timestamp('dibatalkan_pada')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('item_pesanan_pengadaan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pesanan_pengadaan_id')->constrained('pesanan_pengadaan')->restrictOnDelete();
            $table->foreignId('produk_id')->nullable()->constrained('produks')->nullOnDelete();
            $table->string('nama_produk');
            $table->unsignedBigInteger('jumlah_dipesan');
            $table->unsignedBigInteger('jumlah_diterima')->nullable();
            $table->bigInteger('stok_sebelum')->nullable();
            $table->bigInteger('stok_sesudah')->nullable();
            $table->timestamps();
            $table->unique(['pesanan_pengadaan_id', 'produk_id'], 'item_pengadaan_pesanan_produk_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_pesanan_pengadaan');
        Schema::dropIfExists('pesanan_pengadaan');
    }
};
