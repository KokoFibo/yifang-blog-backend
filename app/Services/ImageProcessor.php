<?php

namespace App\Services;

use App\Models\Media;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;

/**
 * Pipeline gambar: validasi isi file -> auto-rotate -> hapus metadata -> resize -> WebP
 * (+ varian responsif 480/800/1200 dan gambar OG 1200x630) -> storage (S3/lokal) + tabel media.
 */
class ImageProcessor
{
    private ImageManager $manager;

    public function __construct(private MediaStorage $storage)
    {
        $this->manager = new ImageManager(extension_loaded('imagick') ? new ImagickDriver : new GdDriver);
    }

    /** Deteksi tipe dari isi file (bukan dari nama/Content-Type yang bisa dipalsukan). */
    public static function sniff(string $buf): ?string
    {
        if (strlen($buf) < 12) {
            return null;
        }
        if (str_starts_with($buf, "\xFF\xD8\xFF")) {
            return 'jpeg';
        }
        if (str_starts_with($buf, "\x89PNG\r\n\x1a\n")) {
            return 'png';
        }
        if (str_starts_with($buf, 'GIF8')) {
            return 'gif';
        }
        if (substr($buf, 0, 4) === 'RIFF' && substr($buf, 8, 4) === 'WEBP') {
            return 'webp';
        }
        if (substr($buf, 4, 4) === 'ftyp' && preg_match('/avif|avis/', substr($buf, 8, 8))) {
            return 'avif';
        }

        return null;
    }

    /**
     * @param  string  $baseName  nama file dasar (ASCII) dari slug judul
     * @return array<string, mixed>  data media + info gambar untuk disisipkan ke artikel
     */
    public function process(string $input, string $baseName, string $kind, string $alt, ?User $user, ?int $targetWidth = null): array
    {
        $max = (int) config('yifang.media.max_upload_bytes');
        if (strlen($input) > $max) {
            throw ValidationException::withMessages(['file' => __('Ukuran file maksimal 12 MB')]);
        }
        if (! self::sniff($input)) {
            throw ValidationException::withMessages(['file' => __('Format tidak didukung. Gunakan JPG, PNG, WebP, GIF, atau AVIF')]);
        }

        $info = @getimagesizefromstring($input);
        if (! $info || ! $info[0] || ! $info[1]) {
            throw ValidationException::withMessages(['file' => __('File gambar rusak atau tidak bisa dibaca')]);
        }
        if ($info[0] * $info[1] > (int) config('yifang.media.max_pixels')) {
            throw ValidationException::withMessages(['file' => __('Dimensi gambar terlalu besar')]);
        }

        $folder = $this->storage->prefix().'/'.gmdate('Y').'/'.gmdate('m');
        [$base, $key] = $this->uniqueKey($folder, $baseName);
        $bytesIn = strlen($input);

        // ---- Gambar OG: tepat 1200x630 ----
        if ($kind === 'og') {
            $bin = (string) $this->load($input)->cover(1200, 630)->toWebp(quality: 82);
            $url = $this->storage->put($key, $bin);
            $media = $this->insert([
                'storage_key' => $key, 'url' => $url, 'kind' => $kind, 'alt' => $alt, 'width' => 1200, 'height' => 630,
                'bytes_original' => $bytesIn, 'bytes_stored' => strlen($bin),
                'variants' => [['key' => $key, 'url' => $url, 'width' => 1200]],
            ], $user);

            return $media->toDto() + [
                'inline_url' => $url, 'inline_width' => 1200, 'inline_height' => 630, 'inline_srcset' => null,
                'bytes_in' => $bytesIn, 'bytes_out' => strlen($bin),
            ];
        }

        // ---- Gambar utama ----
        $widthLimit = $targetWidth ?: (int) config('yifang.media.max_width');
        $main = $this->load($input)->scaleDown(width: max(1, min($widthLimit, (int) config('yifang.media.max_width'))));
        $width = $main->width();
        $height = $main->height();
        $mainBin = (string) $main->toWebp(quality: 80);
        $mainUrl = $this->storage->put($key, $mainBin);

        $variants = [];
        foreach ((array) config('yifang.media.variant_widths') as $w) {
            if ($w >= $width) {
                continue;
            }
            $bin = (string) $this->load($input)->scaleDown(width: $w)->toWebp(quality: 78);
            $vKey = "{$folder}/{$base}-{$w}.webp";
            $variants[] = ['key' => $vKey, 'url' => $this->storage->put($vKey, $bin), 'width' => $w];
        }

        $ogUrl = null;
        if ($kind === 'cover') {
            $bin = (string) $this->load($input)->cover(1200, 630)->toWebp(quality: 82);
            $oKey = "{$folder}/{$base}-og.webp";
            $ogUrl = $this->storage->put($oKey, $bin);
            $variants[] = ['key' => $oKey, 'url' => $ogUrl, 'width' => 1200];
        }

        $sized = array_values(array_filter($variants, fn ($v) => ! str_ends_with($v['key'], '-og.webp')));
        $srcsetParts = array_map(fn ($v) => "{$v['url']} {$v['width']}w", $sized);
        $srcsetParts[] = "{$mainUrl} {$width}w";
        $srcset = implode(', ', $srcsetParts);

        // Untuk gambar di dalam artikel: varian <=1200px agar halaman tidak berat
        $use1200 = null;
        if ($width > 1200) {
            foreach ($sized as $v) {
                if ($v['width'] === 1200) {
                    $use1200 = $v;
                }
            }
        }
        $inlineUrl = $use1200 ? $use1200['url'] : $mainUrl;
        $inlineWidth = $use1200 ? 1200 : $width;
        $inlineHeight = $height && $width ? (int) round(($inlineWidth * $height) / $width) : 0;
        $inlineParts = array_map(
            fn ($v) => "{$v['url']} {$v['width']}w",
            array_values(array_filter($sized, fn ($v) => $v['width'] <= $inlineWidth))
        );
        if (! $use1200) {
            $inlineParts[] = "{$mainUrl} {$width}w";
        }

        $media = $this->insert([
            'storage_key' => $key, 'url' => $mainUrl, 'kind' => $kind, 'alt' => $alt, 'width' => $width, 'height' => $height,
            'bytes_original' => $bytesIn, 'bytes_stored' => strlen($mainBin), 'srcset' => $srcset, 'og_url' => $ogUrl,
            'variants' => $variants,
        ], $user);

        return $media->toDto() + [
            'inline_url' => $inlineUrl,
            'inline_width' => $inlineWidth,
            'inline_height' => $inlineHeight,
            'inline_srcset' => count($inlineParts) > 1 ? implode(', ', $inlineParts) : null,
            'bytes_in' => $bytesIn,
            'bytes_out' => strlen($mainBin),
        ];
    }

    /** Baca gambar, putar sesuai EXIF, dan buang metadata. */
    private function load(string $input): \Intervention\Image\Interfaces\ImageInterface
    {
        $img = $this->manager->read($input)->orient();

        $native = $img->core()->native();
        if ($native instanceof \Imagick) {
            $native->stripImage();
        }

        return $img;
    }

    private function uniqueKey(string $folder, string $base): array
    {
        $name = $base !== '' ? $base : 'gambar';
        for ($i = 2; $i < 300; $i++) {
            $key = "{$folder}/{$name}.webp";
            if (! Media::withTrashed()->where('storage_key', $key)->exists()) {
                return [$name, $key];
            }
            $name = "{$base}-{$i}";
        }
        $rnd = $base.'-'.base_convert((string) time(), 10, 36);

        return [$rnd, "{$folder}/{$rnd}.webp"];
    }

    private function insert(array $data, ?User $user): Media
    {
        return Media::create($data + ['created_by' => $user?->id]);
    }
}
