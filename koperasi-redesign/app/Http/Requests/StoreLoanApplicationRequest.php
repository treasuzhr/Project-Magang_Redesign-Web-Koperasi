<?php

namespace App\Http\Requests;

use App\LoanSimulator;
use App\Models\Pinjaman;
use App\Models\PinjamanJenis;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLoanApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'anggota' && $this->user()->anggota()->where('status', 'aktif')->exists();
    }

    public function validationData(): array
    {
        $data = parent::validationData();
        $data['loan_total'] = LoanSimulator::normalizeAmount($data['loan_total'] ?? null) ?? ($data['loan_total'] ?? null);

        return $data;
    }

    public function rules(): array
    {
        $kind = is_string($this->input('loan_type')) ? PinjamanJenis::where('kode', $this->input('loan_type'))->first() : null;
        $requiresAkad = $this->routeIs('anggota.pinjaman.submit') && $kind?->requiresAkadDocument();

        $extra = $this->routeIs('anggota.pinjaman.submit')
            && $kind?->requiresExtraDocuments((int) LoanSimulator::normalizeAmount($this->input('loan_total')));
        $documentRules = ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:2048'];

        return [
            'loan_type' => ['bail', 'required', 'string', Rule::in(PinjamanJenis::KODE), Rule::exists('pinjaman_jenis', 'kode')],
            'loan_total' => ['bail', 'required', 'integer', 'min:1', 'max:'.($kind?->plafon_maks ?? PHP_INT_MAX)],
            'loan_term' => ['bail', 'required', 'integer', 'min:1', 'max:'.($kind?->tenor_maks ?? 65535)],
            'payment_method' => [$this->routeIs('anggota.pinjaman.simulasi') ? 'sometimes' : 'required', Rule::in(Pinjaman::METODE_BAYAR)],
            'akad_document' => ['bail', $requiresAkad ? 'required' : 'prohibited', ...$documentRules],
            'insurance_document' => ['bail', $extra ? 'required' : 'prohibited', ...$documentRules],
            'heir_selfie' => ['bail', $extra ? 'required' : 'prohibited', 'nullable', 'file', 'mimes:jpg,jpeg,png', 'extensions:jpg,jpeg,png', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'loan_type.required' => 'Pilih jenis pinjaman dulu.', 'loan_type.string' => 'Pilih jenis pinjaman dulu.',
            'loan_type.in' => 'Pilih jenis pinjaman dulu.', 'loan_type.exists' => 'Pilih jenis pinjaman dulu.',
            'loan_total.required' => 'Total pinjaman wajib diisi dengan angka, contoh 10000000.',
            'loan_total.integer' => 'Total pinjaman wajib diisi dengan angka, contoh 10000000.',
            'loan_total.min' => 'Total pinjaman wajib diisi dengan angka, contoh 10000000.',
            'loan_total.max' => 'Total pinjaman melebihi plafon jenis pinjaman yang dipilih.',
            'loan_term.required' => 'Tenor wajib diisi dengan angka bulat, contoh 12.',
            'loan_term.integer' => 'Tenor wajib diisi dengan angka bulat, contoh 12.',
            'loan_term.min' => 'Tenor wajib diisi dengan angka bulat, contoh 12.',
            'loan_term.max' => 'Tenor melebihi batas jenis pinjaman yang dipilih.',
            'payment_method.required' => 'Pilih metode pembayaran dulu.',
            'payment_method.in' => 'Pilih metode pembayaran dulu.',
            'akad_document.required' => 'Unggah dokumen akad murabahah yang sudah diisi.',
            'akad_document.prohibited' => 'Dokumen akad hanya dapat diunggah untuk jenis pinjaman yang menggunakan akad.',
            'akad_document.file' => 'Pilih berkas PDF untuk dokumen akad.',
            'akad_document.mimes' => 'Dokumen akad harus berupa PDF, JPG, atau PNG.',
            'akad_document.extensions' => 'Dokumen akad harus berupa PDF, JPG, atau PNG.',
            'akad_document.max' => 'Ukuran dokumen akad maksimal 2 MB.',
            'akad_document.uploaded' => 'Dokumen akad gagal diunggah. Pilih kembali berkas PDF maksimal 2 MB.',
        ];
    }
}
