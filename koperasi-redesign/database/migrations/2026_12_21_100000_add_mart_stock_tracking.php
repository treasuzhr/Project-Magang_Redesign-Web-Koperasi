<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produks', function (Blueprint $table): void {
            $table->unsignedInteger('stok')->default(0);
        });

        Schema::table('pesanans', function (Blueprint $table): void {
            $table->boolean('stok_dikurangi')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('pesanans', function (Blueprint $table): void {
            $table->dropColumn('stok_dikurangi');
        });

        Schema::table('produks', function (Blueprint $table): void {
            $table->dropColumn('stok');
        });
    }
};
