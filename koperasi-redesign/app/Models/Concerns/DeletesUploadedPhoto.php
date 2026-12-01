<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

trait DeletesUploadedPhoto
{
    abstract protected function uploadedPhotoDirectory(): string;

    protected static function bootDeletesUploadedPhoto(): void
    {
        static::updated(function (Model $record): void {
            $oldPhoto = $record->getOriginal('foto');

            if ($oldPhoto !== $record->getAttribute('foto')) {
                $record->deleteUploadedPhoto($oldPhoto);
            }
        });

        static::deleted(fn (Model $record) => $record->deleteUploadedPhoto($record->getAttribute('foto')));
    }

    private function deleteUploadedPhoto(?string $path): void
    {
        if (! is_string($path)
            || ! str_starts_with($path, $this->uploadedPhotoDirectory().'/')
            || str_contains($path, '..')
            || str_contains($path, '\\')) {
            return;
        }

        Storage::disk('public')->delete($path);
    }
}
