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

    /** URL baca sementara untuk bucket privat; stabil per hari agar cache browser tetap berguna. */
    public function signedUrl(?string $url): ?string
    {
        if (! $url) {
            return $url;
        }

        $key = $this->keyFromUrl($url);
        if ($key === null || $this->driver() !== 's3') {
            return $url;
        }

        return $this->disk()->temporaryUrl($key, now()->addDays(2)->startOfDay());
    }

    public function signedSrcset(?string $srcset): ?string
    {
        if (! $srcset) {
            return $srcset;
        }

        return collect(preg_split('~\s*,\s*~', trim($srcset)) ?: [])
            ->map(function (string $candidate): string {
                $parts = preg_split('~\s+~', trim($candidate), 2) ?: [trim($candidate)];
                $signed = $this->signedUrl($parts[0]) ?? $parts[0];

                return trim($signed.' '.($parts[1] ?? ''));
            })
            ->implode(', ');
    }

    /** Tanda tangani gambar S3 di body artikel agar bucket tetap privat. */
    public function signedHtml(?string $html): ?string
    {
        if (! $html) {
            return $html;
        }

        return preg_replace_callback('~\b(src|srcset|poster)=(["\'])(.*?)\2~i', function (array $match): string {
            $value = html_entity_decode($match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $signed = strtolower($match[1]) === 'srcset'
                ? $this->signedSrcset($value)
                : $this->signedUrl($value);
            $value = htmlspecialchars($signed ?? $value, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);

            return $match[1].'='.$match[2].$value.$match[2];
        }, $html) ?? $html;
    }

    /** Tanda tangani field URL pada DTO gambar tanpa mengubah data tersimpan. */
    public function signedImage(array $image): array
    {
        foreach (['url', 'og_url', 'inline_url'] as $field) {
            if (isset($image[$field])) {
                $image[$field] = $this->signedUrl($image[$field]);
            }
        }
        foreach (['srcset', 'inline_srcset'] as $field) {
            if (isset($image[$field])) {
                $image[$field] = $this->signedSrcset($image[$field]);
            }
        }
        if (isset($image['variants']) && is_array($image['variants'])) {
            $image['variants'] = array_map(function (array $variant): array {
                if (isset($variant['url'])) {
                    $variant['url'] = $this->signedUrl($variant['url']);
                }

                return $variant;
            }, $image['variants']);
        }

        return $image;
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
