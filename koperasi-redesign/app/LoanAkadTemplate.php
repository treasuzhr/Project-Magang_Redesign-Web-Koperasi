<?php

namespace App;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class LoanAkadTemplate
{
    private const WORD_PATH = 'templates/akad-murabahah.docx';

    private const PDF_PATH = 'templates/akad-murabahah.pdf';

    public const MAX_SIZE_KB = 2048;

    public function activePath(): ?string
    {
        $disk = Storage::disk('local');
        foreach ([self::WORD_PATH, self::PDF_PATH] as $path) {
            if ($disk->fileExists($path)) {
                return $disk->path($path);
            }
        }

        $bundledPath = resource_path(self::WORD_PATH);

        return is_file($bundledPath) ? $bundledPath : null;
    }

    public function save(mixed $file, string $errorField): void
    {
        abort_unless(auth()->user()?->role === 'admin', 403);

        if (! $file instanceof UploadedFile || ! $file->isValid() || strtolower($file->getClientOriginalExtension()) !== 'docx' || $file->getSize() > self::MAX_SIZE_KB * 1024) {
            throw ValidationException::withMessages([$errorField => 'Pilih file Word (.docx) maksimal 2 MB.']);
        }

        $disk = Storage::disk('local');
        $filename = Str::ulid().'.docx';
        $staged = 'templates/'.$filename;

        try {
            if (! $file->storeAs('templates', $filename, 'local')) {
                throw ValidationException::withMessages([$errorField => 'Template gagal disimpan. Coba unggah kembali.']);
            }

            if (! $this->isWordDocument($disk->path($staged))) {
                throw ValidationException::withMessages([$errorField => 'Isi berkas harus berupa dokumen Word (.docx) yang valid.']);
            }

            if (! $disk->move($staged, self::WORD_PATH)) {
                throw ValidationException::withMessages([$errorField => 'Template gagal disimpan. Coba unggah kembali.']);
            }
        } finally {
            $disk->delete($staged);
        }
    }

    private function isWordDocument(string $path): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            return $zip->locateName('[Content_Types].xml') !== false && $zip->locateName('word/document.xml') !== false;
        } finally {
            $zip->close();
        }
    }
}
