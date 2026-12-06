<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shu_anggotas', function (Blueprint $table): void {
            $table->bigInteger('shu')->change();
        });
    }

    public function down(): void
    {
        $adjustments = DB::table('shu_anggotas')->where('kode_komponen', 'impor_selisih')->get();
        foreach ($adjustments as $adjustment) {
            $target = DB::table('shu_anggotas')
                ->where('shu_periode_id', $adjustment->shu_periode_id)
                ->where('anggota_id', $adjustment->anggota_id)
                ->where('kode_komponen', '!=', 'impor_selisih')
                ->orderByDesc('shu')
                ->first();

            if ($target === null) {
                throw new RuntimeException('SHU rekonsiliasi tidak dapat dikembalikan ke komponen asal dengan aman.');
            }

            $amount = (int) $target->shu;
            $delta = (int) $adjustment->shu;
            if ($delta < -$amount || $delta > PHP_INT_MAX - $amount) {
                throw new RuntimeException('SHU rekonsiliasi tidak dapat dikembalikan ke komponen asal dengan aman.');
            }

            DB::table('shu_anggotas')->where('id', $target->id)->update(['shu' => $amount + $delta]);
            DB::table('shu_anggotas')->where('id', $adjustment->id)->delete();
        }
        DB::table('shu_komponens')->where('kode', 'impor_selisih')->delete();

        Schema::table('shu_anggotas', function (Blueprint $table): void {
            $table->unsignedBigInteger('shu')->change();
        });
    }
};
