<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Fungsi teks untuk slug dan nama file gambar (padanan src/lib/seo-text.ts aplikasi lama). */
final class Text
{
    private const STOPWORDS = [
        // Indonesia
        'yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'dengan', 'pada', 'dalam', 'ini', 'itu', 'adalah', 'atau', 'agar',
        'bagi', 'serta', 'oleh', 'akan', 'sebagai', 'bahwa', 'juga', 'para', 'sebuah', 'suatu', 'per', 'lebih',
        'sangat', 'apa', 'bagaimana', 'mengapa', 'kenapa', 'saat', 'ketika',
        // Inggris
        'the', 'a', 'an', 'and', 'of', 'to', 'in', 'for', 'on', 'with', 'at', 'by', 'from', 'is', 'are', 'be', 'as', 'or',
    ];

    /** Slug dasar: huruf kecil, tanpa aksen, hanya a-z0-9 dan tanda hubung. */
    public static function slugify(string $input, int $maxLen = 100): string
    {
        $s = Str::lower(Str::ascii($input));
        $s = str_replace('&', ' dan ', $s);
        $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
        $s = trim($s, '-');
        $s = substr($s, 0, $maxLen);

        return rtrim($s, '-');
    }

    /** Slug ramah SEO dari judul: tanpa kata sambung, maks ~60 karakter, dipotong di batas kata. */
    public static function seoSlug(string $title, int $maxLen = 60): string
    {
        $ascii = Str::lower(Str::ascii($title));
        $words = preg_split('/[^a-z0-9]+/', $ascii, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (! $words) {
            return '';
        }

        $meaningful = array_values(array_filter($words, fn ($w) => ! in_array($w, self::STOPWORDS, true)));
        $pick = count($meaningful) >= 3 ? $meaningful : $words;

        $out = '';
        foreach ($pick as $w) {
            $next = $out === '' ? $w : "{$out}-{$w}";
            if (strlen($next) > $maxLen) {
                break;
            }
            $out = $next;
        }
        if ($out === '') {
            $out = substr($pick[0], 0, $maxLen);
        }

        return strlen($out) < 3 ? '' : $out;
    }

    /** Nama file gambar: mengikuti slug judul (+ alt text untuk gambar di isi artikel). */
    public static function imageBaseName(string $slug, string $kind, string $alt = ''): string
    {
        $base = self::slugify($slug, 70) ?: 'gambar';
        if ($kind === 'cover') {
            return $base;
        }
        if ($kind === 'og') {
            return "{$base}-og-image";
        }
        $altPart = self::seoSlug($alt, 40);

        return $altPart !== '' ? "{$base}-{$altPart}" : "{$base}-gambar";
    }

    /** Slug Mandarin: karakter Han + huruf/angka Latin, dipisah tanda hubung. */
    public static function slugifyHan(string $input, int $maxChars = 24): string
    {
        $s = class_exists(\Normalizer::class) ? (\Normalizer::normalize($input, \Normalizer::FORM_KC) ?: $input) : $input;
        $s = mb_strtolower($s);
        // spasi di sebelah huruf Han dihapus ("个 汉语" -> "个汉语")
        $s = preg_replace('/\s+(?=\p{Han})|(?<=\p{Han})\s+/u', '', $s) ?? $s;
        $s = preg_replace('/[^\p{Han}a-z0-9]+/u', '-', $s) ?? $s;
        $s = trim($s, '-');
        $s = mb_substr($s, 0, $maxChars);

        return rtrim($s, '-');
    }

    /** Slug Mandarin otomatis dari judul: bagian sebelum tanda baca pertama. */
    public static function zhSlug(string $title, int $maxChars = 20): string
    {
        $parts = preg_split('/[：:，,。！？!?、|—\-–（）()【】\[\]]/u', $title);
        $head = $parts[0] ?? $title;

        return self::slugifyHan(mb_strlen($head) >= 4 ? $head : $title, $maxChars);
    }

    /** Nama kategori: tanpa karakter kontrol/tag, spasi dirapikan, maks 40 karakter. */
    public static function cleanName(mixed $raw): string
    {
        $s = preg_replace('/[\x00-\x1f<>]/u', '', (string) $raw) ?? '';
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');

        return mb_substr($s, 0, 40);
    }
}
