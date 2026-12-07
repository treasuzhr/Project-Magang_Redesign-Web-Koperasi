<?php

namespace App\Filament\Support;

use App\PublicImageUrl;
use Filament\Forms\Components\FileUpload;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

class PublicImageUpload
{
    public static function make(string $name, string $label, string $directory): FileUpload
    {
        return FileUpload::make($name)
            ->label($label)
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->rules(['mimes:jpg,jpeg,png,webp', 'max:2048'])
            ->maxSize(2048)
            ->disk('public')
            ->directory($directory)
            ->visibility('public')
            ->preventFilePathTampering(true, fn (string $file): bool =>
                (str_starts_with($file, 'assets/') || str_starts_with($file, 'images/demo/') || str_starts_with($file, $directory.'/'))
                && app(PublicImageUrl::class)->exists($file))
            ->fetchFileInformation(false)
            ->getUploadedFileNameForStorageUsing(function (TemporaryUploadedFile $file): string {
                $extension = match ($file->getMimeType()) {
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    default => throw new RuntimeException('Tipe gambar unggahan tidak didukung.'),
                };

                return Str::uuid().'.'.$extension;
            })
            ->getUploadedFileUsing(function (string $file): ?array {
                return app(PublicImageUrl::class)->uploadedFile($file);
            });
    }
}
