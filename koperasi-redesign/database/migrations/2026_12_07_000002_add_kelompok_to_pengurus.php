<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengurus', function (Blueprint $table): void {
            $table->string('kelompok', 20)->nullable()->after('jabatan');
            $table->index(['periode', 'kelompok']);
        });

        DB::table('pengurus')->select(['id', 'jabatan'])->orderBy('id')->each(function (object $person): void {
            $group = str_starts_with($person->jabatan, 'Pembina')
                ? 'pembina'
                : (str_starts_with($person->jabatan, 'Ka Unit') ? 'unit' : 'pengurus');

            DB::table('pengurus')->where('id', $person->id)->update(['kelompok' => $group]);
        });
    }

    public function down(): void
    {
        Schema::table('pengurus', function (Blueprint $table): void {
            $table->dropIndex(['periode', 'kelompok']);
            $table->dropColumn('kelompok');
        });
    }
};
