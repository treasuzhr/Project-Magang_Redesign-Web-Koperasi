<?php

namespace App;

use App\Events\AdminQueueCreated;
use App\Models\Anggota;
use App\Models\Pinjaman;
use App\Models\PinjamanJenis;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class LoanApplication
{
    // konfirmasi ke pengurus: sementara hanya satu pengajuan diajukan per anggota dan jenis.
    public const ONE_PENDING_PER_KIND = true;

    public function __construct(private LoanSimulator $simulator) {}

    /** @param array{loan_type: string, loan_total: string|int, loan_term: string|int, payment_method: string, akad_document?: UploadedFile|null} $data */
    public function submit(Anggota $anggota, array $data): Pinjaman
    {
        $document = $data['akad_document'] ?? null;
        $code = 'PIN-'.Str::ulid();
        $filename = $code.'.pdf';
        $path = $document === null ? null : 'akad/'.$filename;

        $submit = function () use ($anggota, $data, $code, $document, $filename, $path): Pinjaman {
            // Lock the member row to serialize duplicate checks, including the first application.
            $member = Anggota::whereKey($anggota->id)->lockForUpdate()->firstOrFail();
            abort_unless($member->status === 'aktif', 403);
            $kind = PinjamanJenis::where('kode', $data['loan_type'])->lockForUpdate()->firstOrFail();
            if ((int) $data['loan_total'] > $kind->plafon_maks || (int) $data['loan_term'] > $kind->tenor_maks) {
                throw ValidationException::withMessages(['loan_type' => 'Ketentuan pinjaman berubah. Periksa kembali jumlah dan tenor.']);
            }
            if (self::ONE_PENDING_PER_KIND && $member->pinjamans()->where('pinjaman_jenis_id', $kind->id)->where('status', 'diajukan')->exists()) {
                throw ValidationException::withMessages(['loan_type' => 'Masih ada pengajuan untuk jenis pinjaman ini yang sedang diproses.']);
            }
            $requiresAkad = $kind->requiresAkadDocument();
            if ($requiresAkad && $document === null) {
                throw ValidationException::withMessages(['akad_document' => 'Unggah dokumen akad murabahah yang sudah diisi.']);
            }
            if (! $requiresAkad && $document !== null) {
                throw ValidationException::withMessages(['akad_document' => 'Jenis pinjaman ini tidak menggunakan dokumen akad.']);
            }
            // Recalculate on submit; estimates are not stored and do not create installments.
            $this->simulator->calculate((int) $data['loan_total'], (int) $data['loan_term'], $kind->bunga_persen_per_bulan);

            $loan = $member->pinjamans()->create([
                'pinjaman_jenis_id' => $kind->id, 'kode' => $code,
                'jumlah' => (int) $data['loan_total'], 'tenor_bulan' => (int) $data['loan_term'],
                'bunga_persen_per_bulan' => $kind->bunga_persen_per_bulan,
                'metode_bayar' => $data['payment_method'], 'status' => 'diajukan',
                'tanggal_pengajuan' => today()->toDateString(),
                'dokumen_akad_path' => $path,
            ]);

            if ($document !== null && ! $document->storeAs('akad', $filename, 'local')) {
                throw ValidationException::withMessages(['akad_document' => 'Dokumen akad gagal disimpan. Coba unggah kembali.']);
            }

            event(new AdminQueueCreated('loans', $loan->id));

            return $loan;
        };

        try {
            return DB::transaction($submit, 3);
        } catch (Throwable $exception) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }
    }
}
