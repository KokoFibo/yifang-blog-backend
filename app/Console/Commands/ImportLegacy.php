<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Menyalin konten dari database aplikasi lama (admin Astro) ke database CMS baru:
 * kategori, artikel, relasi kategori, media, dan riwayat slug. Akun pengguna lama TIDAK disalin
 * (akun dibuat ulang dari menu Pengguna); "dibuat oleh" dipetakan lewat email bila ada yang cocok.
 *
 * Jalankan:  php artisan yifang:import-legacy            (isi LEGACY_DB_* di .env)
 *            php artisan yifang:import-legacy --fresh    (kosongkan konten di database baru dulu)
 */
class ImportLegacy extends Command
{
    protected $signature = 'yifang:import-legacy {--fresh : Kosongkan konten di database baru sebelum impor} {--dry-run : Hanya hitung, tanpa menulis}';

    protected $description = 'Impor kategori, artikel, media, dan riwayat slug dari database aplikasi lama';

    public function handle(): int
    {
        $legacy = DB::connection('legacy');

        try {
            $legacy->getPdo();
        } catch (\Throwable $e) {
            $this->error('Tidak bisa terhubung ke database lama: '.$e->getMessage());
            $this->line('Periksa LEGACY_DB_HOST / LEGACY_DB_DATABASE / LEGACY_DB_USERNAME / LEGACY_DB_PASSWORD di .env');

            return self::FAILURE;
        }

        $counts = [
            'categories' => $legacy->table('categories')->count(),
            'posts' => $legacy->table('posts')->count(),
            'post_categories' => $legacy->table('post_categories')->count(),
            'media' => $legacy->table('media')->count(),
            'slug_history' => $legacy->table('slug_history')->count(),
        ];
        $this->table(['Tabel lama', 'Baris'], collect($counts)->map(fn ($n, $t) => [$t, $n])->values()->all());

        if ($this->option('dry-run')) {
            $this->info('Dry-run: tidak ada yang ditulis.');

            return self::SUCCESS;
        }

        if (! $this->option('fresh') && DB::table('posts')->exists()) {
            $this->error('Database baru sudah berisi artikel. Pakai --fresh untuk menimpa, atau kosongkan dulu.');

            return self::FAILURE;
        }

        // pemetaan pembuat: id pengguna lama -> id pengguna baru (berdasarkan email)
        $userMap = [];
        foreach ($legacy->table('users')->get(['id', 'email']) as $old) {
            if ($old->email && ($new = User::where('email', $old->email)->value('id'))) {
                $userMap[$old->id] = $new;
            }
        }
        $map = fn ($oldId) => $oldId ? ($userMap[$oldId] ?? null) : null;

        // TRUNCATE menyebabkan commit implisit di MySQL, jadi dilakukan sebelum transaksi impor
        if ($this->option('fresh')) {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
            foreach (['slug_history', 'post_categories', 'posts', 'media', 'categories'] as $t) {
                DB::table($t)->truncate();
            }
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        DB::transaction(function () use ($legacy, $map) {
            $legacy->table('categories')->orderBy('id')->chunk(200, function ($rows) {
                DB::table('categories')->insert($rows->map(fn ($r) => [
                    'id' => $r->id, 'slug' => $r->slug, 'name_en' => $r->name_en, 'name_zh' => $r->name_zh,
                    'created_at' => $r->created_at, 'updated_at' => $r->created_at,
                ])->all());
            });

            $legacy->table('posts')->orderBy('id')->chunk(100, function ($rows) use ($map) {
                DB::table('posts')->insert($rows->map(fn ($r) => [
                    'id' => $r->id, 'lang' => $r->lang, 'slug' => $r->slug, 'translation_key' => $r->translation_key,
                    'title' => $r->title, 'description' => $r->description, 'body' => $r->body, 'format' => $r->format,
                    'content_lang' => $r->content_lang, 'status' => $r->status, 'pub_date' => $r->pub_date,
                    'updated_date' => $r->updated_date, 'author_name' => $r->author_name,
                    'cover_url' => $r->cover_url, 'cover_alt' => $r->cover_alt, 'cover_srcset' => $r->cover_srcset,
                    'cover_og_url' => $r->cover_og_url, 'og_url' => $r->og_url,
                    'created_by' => $map($r->created_by), 'updated_by' => $map($r->updated_by),
                    'deleted_at' => $r->deleted_at, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at,
                ])->all());
            });

            $legacy->table('post_categories')->orderBy('post_id')->chunk(500, function ($rows) {
                DB::table('post_categories')->insert($rows->map(fn ($r) => [
                    'post_id' => $r->post_id, 'category_id' => $r->category_id, 'position' => $r->position,
                ])->all());
            });

            $legacy->table('media')->orderBy('id')->chunk(200, function ($rows) use ($map) {
                DB::table('media')->insert($rows->map(fn ($r) => [
                    'id' => $r->id, 'storage_key' => $r->storage_key, 'url' => $r->url, 'kind' => $r->kind, 'alt' => $r->alt,
                    'width' => $r->width, 'height' => $r->height, 'bytes_original' => $r->bytes_original,
                    'bytes_stored' => $r->bytes_stored, 'srcset' => $r->srcset, 'og_url' => $r->og_url,
                    'variants' => $r->variants, 'created_by' => $map($r->created_by), 'deleted_at' => $r->deleted_at,
                    'created_at' => $r->created_at, 'updated_at' => $r->created_at,
                ])->all());
            });

            $legacy->table('slug_history')->orderBy('id')->chunk(500, function ($rows) {
                DB::table('slug_history')->insert($rows->map(fn ($r) => [
                    'id' => $r->id, 'post_id' => $r->post_id, 'lang' => $r->lang, 'old_slug' => $r->old_slug, 'created_at' => $r->created_at,
                ])->all());
            });
        });

        $this->info('Impor selesai.');
        $this->line('URL gambar di artikel tetap menunjuk storage lama. Jika bucket S3 sama, atur S3_BUCKET/S3_PUBLIC_BASE_URL agar tetap berlaku.');

        return self::SUCCESS;
    }
}
