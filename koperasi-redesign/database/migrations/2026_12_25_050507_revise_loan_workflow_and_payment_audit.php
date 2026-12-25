<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pinjamans', function (Blueprint $table): void {
            $table->foreignId('berkas_diperiksa_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('berkas_diperiksa_pada')->nullable();
            $table->string('rejected_by', 32)->nullable();
            $table->foreignId('rejection_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_note')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->string('dokumen_asuransi_path')->nullable();
            $table->string('foto_ahli_waris_path')->nullable();
        });

        Schema::table('angsurans', function (Blueprint $table): void {
            $table->string('jenis_pembayaran', 24)->nullable();
            $table->unsignedBigInteger('pokok_tambahan')->default(0);
        });

        // Legacy unit approval is evidence of a completed unit review.
        DB::table('pinjamans')->whereNotNull('disetujui_unit_pada')->update([
            'berkas_diperiksa_oleh' => DB::raw('disetujui_unit_oleh'),
            'berkas_diperiksa_pada' => DB::raw('disetujui_unit_pada'),
        ]);

        // Preserve final decisions and original actor IDs. The historical actor
        // may be unknown, for example after deletion of a former officer.
        DB::table('pinjamans')->where('status', 'ditolak')->update([
            'rejected_by' => DB::table('users')->select('role')
                ->whereColumn('users.id', 'pinjamans.ditolak_oleh')
                ->whereIn('role', ['kepala_unit', 'juru_bayar', 'ketua_primkop']),
            'rejection_reason' => DB::raw('catatan_admin'),
        ]);
        DB::table('angsurans')->where('status', 'lunas')->update(['jenis_pembayaran' => 'biasa']);
    }

    public function down(): void
    {
        DB::table('pinjamans')->where('status', 'menunggu_penolakan_kanit')->update(['status' => 'diajukan']);

        Schema::table('angsurans', function (Blueprint $table): void {
            $table->dropColumn(['jenis_pembayaran', 'pokok_tambahan']);
        });

        Schema::table('pinjamans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('berkas_diperiksa_oleh');
            $table->dropConstrainedForeignId('rejection_requested_by');
            $table->dropColumn([
                'berkas_diperiksa_pada', 'rejected_by', 'rejection_note', 'rejection_reason',
                'dokumen_asuransi_path', 'foto_ahli_waris_path',
            ]);
        });
    }
};
