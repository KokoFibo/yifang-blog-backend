<?php

$bool = fn ($v, $default = false) => filter_var($v ?? $default, FILTER_VALIDATE_BOOLEAN);

$appUrl = rtrim((string) env('APP_URL', 'http://localhost'), '/');
$bucket = env('S3_BUCKET');
$region = env('S3_REGION', 'ap-southeast-1');

return [
    /*
    |--------------------------------------------------------------------------
    | Penyimpanan gambar
    |--------------------------------------------------------------------------
    | S3_BUCKET terisi  -> AWS S3 (WebP + varian responsif).
    | S3_BUCKET kosong  -> folder lokal public/uploads (development).
    */
    'media' => [
        'disk' => $bucket ? 's3' : 'media_local',
        'prefix' => trim((string) env('S3_PREFIX', 'blog'), '/'),
        'public_base_url' => rtrim(
            (string) (env('S3_PUBLIC_BASE_URL')
                ?: ($bucket ? "https://{$bucket}.s3.{$region}.amazonaws.com" : "{$appUrl}/uploads")),
            '/'
        ),
        'max_upload_bytes' => 12 * 1024 * 1024,
        'max_pixels' => 80_000_000,
        'max_width' => 1600,
        'editor_width' => 675,
        'hero_width' => 2000,
        'variant_widths' => [480, 800, 1200],
    ],

    /*
    |--------------------------------------------------------------------------
    | Frontend (Astro)
    |--------------------------------------------------------------------------
    */
    'frontend' => [
        // Alamat situs publik (untuk tautan "Lihat di situs" dan gambar lama /images/...)
        'url' => rtrim((string) env('FRONTEND_URL', 'https://yifang.co.id'), '/'),
        // Token yang harus dikirim Astro saat build ke /api/public/* (Authorization: Bearer ...)
        'api_token' => env('FRONTEND_API_TOKEN'),
        // Perintah build ulang situs statis (dijalankan di server). Kosong = tombol Terbitkan nonaktif.
        'rebuild_enabled' => $bool(env('REBUILD_ENABLED'), true),
        'rebuild_command' => env('FRONTEND_REBUILD_CMD'),
        'status_file' => env('FRONTEND_STATUS_FILE', storage_path('app/private/build-status.json')),
        'queue_file' => env('FRONTEND_QUEUE_FILE', storage_path('app/private/rebuild.queued')),
    ],

    // Path PHP CLI untuk proses latar belakang (Impor Blog). Kosong = dicari otomatis.
    // Windows contoh: C:/php/php.exe   |   Linux contoh: /usr/bin/php8.3
    'php_cli' => env('PHP_CLI_BINARY'),

    /*
    |--------------------------------------------------------------------------
    | AI: terjemahan English -> Chinese dan saran meta description
    |--------------------------------------------------------------------------
    */
    'ai' => [
        'provider' => env('TRANSLATE_PROVIDER'), // gemini | anthropic | kosong = otomatis
        'gemini_key' => env('GEMINI_API_KEY'),
        'anthropic_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('TRANSLATE_MODEL'),
        'default_models' => [
            'gemini' => 'gemini-3.1-flash-lite',
            'anthropic' => 'claude-sonnet-5-5',
        ],
        'max_calls_per_hour' => 40,
        'timeout' => 170,
    ],

    /*
    |--------------------------------------------------------------------------
    | Akun Developer awal (dipakai oleh: php artisan db:seed)
    |--------------------------------------------------------------------------
    | Akun dibuat dengan "wajib ganti password" saat login pertama.
    */
    'seed' => [
        'developer_name' => env('SEED_DEV_NAME', 'Anton'),
        'developer_email' => env('SEED_DEV_EMAIL', 'kokonacci@gmail.com'),
        'developer_password' => env('SEED_DEV_PASSWORD', '12345678'),
    ],
];
