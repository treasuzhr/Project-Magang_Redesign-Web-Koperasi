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

    /** @param array{loan_type: string, loan_total: string|int, loan_term: string|int, payment_method: string, akad_document?: UploadedFile|null, insurance_document?: UploadedFile|null, heir_selfie?: UploadedFile|null} $data */
    public function submit(Anggota $anggota, array $data): Pinjaman
    {
        $code = 'PIN-'.Str::ulid();
        $paths = [];
        foreach (PinjamanJenis::DOCUMENT_PATHS as $field => $column) {
            if (($file = $data[$field] ?? null) instanceof UploadedFile) {
                $suffix = $field === 'akad_document' ? '' : '-'.$field;
                $paths[$column] = 'akad/'.$code.$suffix.'.'.$file->extension();
            }
        }

        $submit = function () use ($anggota, $data, $code, $paths): Pinjaman {
            // Lock the member row to serialize duplicate checks, including the first application.
            $member = Anggota::whereKey($anggota->id)->lockForUpdate()->firstOrFail();
            abort_unless($member->status === 'aktif', 403);
            $kind = PinjamanJenis::where('kode', $data['loan_type'])->lockForUpdate()->firstOrFail();
            if ((int) $data['loan_total'] > $kind->plafon_maks || (int) $data['loan_term'] > $kind->tenor_maks) {
                throw ValidationException::withMessages(['loan_type' => 'Ketentuan pinjaman berubah. Periksa kembali jumlah dan tenor.']);
            }
            if (self::ONE_PENDING_PER_KIND && $member->pinjamans()->where('pinjaman_jenis_id', $kind->id)->whereIn('status', ['diajukan', Pinjaman::PENDING_REJECTION])->exists()) {
                throw ValidationException::withMessages(['loan_type' => 'Masih ada pengajuan untuk jenis pinjaman ini yang sedang diproses.']);
            }
            foreach (PinjamanJenis::DOCUMENT_PATHS as $field => $column) {
                $required = $field === 'akad_document' ? $kind->requiresAkadDocument() : $kind->requiresExtraDocuments((int) $data['loan_total']);
                if ($required !== isset($paths[$column])) {
                    throw ValidationException::withMessages([$field => $required ? 'Berkas wajib diunggah.' : 'Berkas ini tidak digunakan untuk pengajuan tersebut.']);
                }
            }

            // Recalculate on submit; estimates are not stored and do not create installments.
            $this->simulator->calculate((int) $data['loan_total'], (int) $data['loan_term'], $kind->bunga_persen_per_bulan);

            $loan = $member->pinjamans()->create([
                'pinjaman_jenis_id' => $kind->id, 'kode' => $code,
                'jumlah' => (int) $data['loan_total'], 'tenor_bulan' => (int) $data['loan_term'],
                'bunga_persen_per_bulan' => $kind->bunga_persen_per_bulan,
                'metode_bayar' => $data['payment_method'], 'status' => 'diajukan',
                'tanggal_pengajuan' => today()->toDateString(),
                ...$paths,
            ]);

            foreach (PinjamanJenis::DOCUMENT_PATHS as $field => $column) {
                if (isset($paths[$column]) && ! $data[$field]->storeAs('akad', basename($paths[$column]), 'local')) {
                    throw ValidationException::withMessages([$field => 'Berkas gagal disimpan. Coba unggah kembali.']);
                }
            }
            event(new AdminQueueCreated('loans', $loan->id, (int) $loan->pinjaman_jenis_id));

            return $loan;
        };

        try {
            return DB::transaction($submit, 3);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete(array_values($paths));

            throw $exception;
        }
    }
}
