<?php

namespace App\Console\Commands;

use App\Services\BlogImporter;
use Illuminate\Console\Command;

/**
 * Versi baris perintah dari halaman "Impor Blog":
 *   php artisan yifang:import-markdown "C:/.../content-archive/blog" --images="C:/.../public/images/blogs" [--dry-run] [--overwrite]
 */
class ImportMarkdown extends Command
{
    protected $signature = 'yifang:import-markdown
        {path : Folder yang berisi subfolder en/ dan zh/ (file .md)}
        {--images= : Folder gambar blog (mis. public/images/blogs di frontend); diunggah ke S3 dan URL ditulis ulang}
        {--overwrite : Timpa artikel yang sudah ada (bahasa + slug sama); bawaan: dilewati}
        {--draft : Simpan sebagai draf, bukan terbit}
        {--dry-run : Hanya tampilkan ringkasan}';

    protected $description = 'Impor artikel blog (.md) beserta gambarnya ke database dan storage CMS';

    public function handle(BlogImporter $importer): int
    {
        $path = rtrim((string) $this->argument('path'), '/\\');
        $disc = $importer->discover($path);

        $imagesDir = $this->option('images') ? rtrim((string) $this->option('images'), '/\\') : null;
        if ($imagesDir) {
            if (! is_dir($imagesDir)) {
                $this->error("Folder gambar \"{$imagesDir}\" tidak ditemukan.");

                return self::FAILURE;
            }
            $disc['images'] += $importer->indexImages($imagesDir);
        }

        foreach ($disc['warnings'] as $w) {
            $this->warn($w);
        }
        if (! $disc['items']['en'] && ! $disc['items']['zh']) {
            $this->error('Tidak ada artikel .md yang ditemukan (harus berada di folder en/ atau zh/).');

            return self::FAILURE;
        }

        $plan = $importer->plan($disc, (bool) $this->option('overwrite'));
        $n = $plan['counts'];
        $this->info("Artikel: {$n['en']} EN, {$n['zh']} ZH, {$n['pairs']} pasangan; {$n['existing']} sudah ada di database.");
        $this->info("Gambar dirujuk: {$n['images_referenced']} (ditemukan {$n['images_found']}, hilang {$n['images_missing']}).");
        foreach ($plan['refs'] as $p => $_) {
            if (! isset($disc['images'][strtolower(rawurldecode(basename($p)))])) {
                $this->warn("  hilang: {$p}");
            }
        }

        if ($this->option('dry-run')) {
            $this->info('Dry-run: tidak ada yang ditulis.');

            return self::SUCCESS;
        }

        $importer->run($disc, [
            'overwrite' => (bool) $this->option('overwrite'),
            'upload_images' => (bool) $imagesDir || $n['images_found'] > 0,
            'status' => $this->option('draft') ? 'draft' : 'published',
            'map_file' => storage_path('app/private/import-images-map.json'),
        ], function (string $stage, array $c, ?array $log) {
            if ($log) {
                match ($log[0]) {
                    'warn' => $this->warn($log[1]),
                    'error' => $this->error($log[1]),
                    default => $this->line($log[1]),
                };
            }
        });

        return self::SUCCESS;
    }
}
