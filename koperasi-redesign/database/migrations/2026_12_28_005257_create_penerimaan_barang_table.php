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
        Schema::create('penerimaan_barang', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produk_id')->nullable()->constrained('produks')->nullOnDelete();
            $table->string('nama_produk');
            $table->unsignedBigInteger('jumlah');
            $table->bigInteger('stok_sebelum');
            $table->bigInteger('stok_sesudah');
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('token')->unique();
            $table->timestamps();
            $table->index(['produk_id', 'created_at']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('penerimaan_barang');
    }
};
