<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/** Penyimpanan gambar: AWS S3 (produksi/staging) atau public/uploads (development). */
class MediaStorage
{
    public function disk(): Filesystem
    {
        return Storage::disk(config('yifang.media.disk'));
    }

    public function driver(): string
    {
        return config('yifang.media.disk') === 's3' ? 's3' : 'local';
    }

    public function prefix(): string
    {
        return (string) config('yifang.media.prefix');
    }

    /** Basis URL publik tanpa garis miring di akhir. */
    public function publicBase(): string
    {
        return (string) config('yifang.media.public_base_url');
    }

    public function url(string $key): string
    {
        return $this->publicBase().'/'.ltrim($key, '/');
    }

    public function put(string $key, string $binary, string $contentType = 'image/webp'): string
    {
        $this->disk()->put($key, $binary, [
            'ContentType' => $contentType,
            'CacheControl' => 'public, max-age=31536000, immutable',
        ]);

        return $this->url($key);
    }

    public function delete(string $key): void
    {
        $this->disk()->delete($key);
    }

    /** Kunci dari URL yang dikelola storage ini (atau null bila bukan). */
    public function keyFromUrl(?string $url): ?string
    {
        $base = $this->publicBase().'/';

        return is_string($url) && str_starts_with($url, $base) ? substr($url, strlen($base)) : null;
    }

    /** URL gambar yang boleh disimpan di artikel: storage ini atau gambar statis lama /images/blogs/. */
    public function isAllowedImageUrl(?string $url): bool
    {
        if (! is_string($url) || strlen($url) > 700 || preg_match('/[\s"\'<>\\\\]/', $url) || str_contains($url, '..')) {
            return false;
        }

        return $this->keyFromUrl($url) !== null
            || (bool) preg_match('~^/images/blogs/[^/?#]+\.(webp|png|jpe?g|gif|avif)$~i', $url);
    }
}
