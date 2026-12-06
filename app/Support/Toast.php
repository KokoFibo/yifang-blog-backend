<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Notifikasi singkat yang ditampilkan Toast PrimeVue di layout (dikirim lewat flash session). */
final class Toast
{
    public static function make(string $severity, string $detail, ?string $summary = null): array
    {
        $defaultSummary = match ($severity) {
            'success' => 'Berhasil',
            'info' => 'Info',
            'warn' => 'Perhatian',
            default => 'Gagal',
        };

        return [
            'id' => (string) Str::uuid(),
            'severity' => $severity,
            'summary' => __($summary ?? $defaultSummary),
            'detail' => __($detail),
        ];
    }

    public static function success(string $detail, ?string $summary = null): array
    {
        return self::make('success', $detail, $summary);
    }

    public static function info(string $detail, ?string $summary = null): array
    {
        return self::make('info', $detail, $summary);
    }

    public static function warn(string $detail, ?string $summary = null): array
    {
        return self::make('warn', $detail, $summary);
    }

    public static function error(string $detail, ?string $summary = null): array
    {
        return self::make('error', $detail, $summary);
    }
}
