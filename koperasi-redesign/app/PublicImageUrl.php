<?php

namespace App;

use Illuminate\Support\Facades\Storage;

class PublicImageUrl
{
    private const PLACEHOLDER = 'images/demo/placeholder.png';

    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private const MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function resolve(?string $path): string
    {
        $path = $this->availablePath($path);

        return $path === null ? asset(self::PLACEHOLDER) : $this->urlForPath($path);
    }

    /** @return array{name: string, size: int, type: string, url: string}|null */
    public function uploadedFile(string $path): ?array
    {
        $path = $this->availablePath($path);
        if ($path === null) {
            return null;
        }

        $storage = Storage::disk('public');
        $isPublicAsset = str_starts_with($path, 'assets/') || str_starts_with($path, 'images/demo/');
        $absolutePath = $isPublicAsset ? realpath(public_path($path)) : null;
        $url = $this->urlForPath($path);
        $defaultStorageUrl = rtrim((string) config('app.url'), '/').'/storage/';

        if (! $isPublicAsset && $url === $defaultStorageUrl.$path) {
            $encodedPath = implode('/', array_map('rawurlencode', explode('/', $path)));
            $url = asset('storage/'.$encodedPath);
        }

        return [
            'name' => basename($path),
            'size' => $isPublicAsset ? (int) filesize($absolutePath) : $storage->size($path),
            'type' => $isPublicAsset ? (string) mime_content_type($absolutePath) : (string) $storage->mimeType($path),
            'url' => $url,
        ];
    }

    public function exists(?string $path): bool
    {
        return $this->availablePath($path) !== null;
    }

    private function availablePath(?string $path): ?string
    {
        if (! is_string($path) || $path === '' || preg_match('~(?:^|/)\.\.(?:/|$)~', $path) === 1 || str_contains($path, '\\') || str_starts_with($path, '/') || preg_match('/^[a-z][a-z0-9+.-]*:/i', $path)) {
            return null;
        }

        if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
            return null;
        }

        if (str_starts_with($path, 'assets/') || str_starts_with($path, 'images/demo/')) {
            return $this->validPublicAsset($path) ? $path : null;
        }

        $storage = Storage::disk('public');
        if ($storage->exists($path) && in_array((string) $storage->mimeType($path), self::MIME_TYPES, true)) {
            return $path;
        }

        $bundled = 'assets/images/shared/'.$path;

        return preg_match('~^(?:produk|kategori|site-content)/[^/]+$~', $path) && $this->validPublicAsset($bundled) ? $bundled : null;
    }

    private function validPublicAsset(string $path): bool
    {
        $publicRoot = realpath(public_path());
        $resolved = realpath(public_path($path));

        return $resolved !== false
            && $publicRoot !== false
            && str_starts_with($resolved, $publicRoot.DIRECTORY_SEPARATOR)
            && is_file($resolved)
            && in_array((string) mime_content_type($resolved), self::MIME_TYPES, true);
    }

    private function urlForPath(string $path): string
    {
        if (str_starts_with($path, 'assets/') || str_starts_with($path, 'images/demo/')) {
            return asset(implode('/', array_map('rawurlencode', explode('/', $path))));
        }

        return Storage::disk('public')->url($path);
    }
}
