<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BlogImporter;
use App\Services\ImportRunStore;
use Illuminate\Console\Command;

/**
 * Menjalankan satu proses impor dari halaman "Impor Blog" (dipanggil di latar belakang oleh ImportRunStore::launch).
 * Tidak untuk dipakai langsung; gunakan yifang:import-markdown dari terminal.
 */
class ImportRun extends Command
{
    protected $signature = 'yifang:import-run {run : ID proses (uuid)}';

    protected $description = 'Menjalankan proses impor blog yang dimulai dari halaman admin (latar belakang)';

    protected $hidden = true;

    public function handle(ImportRunStore $store, BlogImporter $importer, AuditLogger $audit): int
    {
        $id = (string) $this->argument('run');
        if (! $store->exists($id)) {
            $this->error('Proses tidak ditemukan.');

            return self::FAILURE;
        }

        @set_time_limit(0);
        @ini_set('memory_limit', '768M');

        $opts = $store->options($id);
        app()->setLocale(in_array($opts['locale'] ?? null, ['en', 'zh'], true) ? $opts['locale'] : 'en');
        $started = gmdate('c');
        $log = [];
        $counters = [];

        $write = function (string $state, string $stage, string $message = '') use ($store, $id, $started, &$log, &$counters) {
            $store->writeStatus($id, [
                'state' => $state,
                'stage' => $stage,
                'counters' => $counters,
                'log' => $log,
                'startedAt' => $started,
                'finishedAt' => in_array($state, ['done', 'error'], true) ? gmdate('c') : null,
                'message' => $message,
            ]);
        };

        $report = function (string $stage, array $c, ?array $line) use (&$log, &$counters, $write) {
            $counters = $c;
            if ($line) {
                $log[] = ['t' => gmdate('H:i:s'), 'level' => $line[0], 'text' => $line[1]];
                $log = array_slice($log, -400);
            }
            $write('running', $stage);
        };

        try {
            $write('running', 'scan', __('Membaca file…'));
            $disc = $importer->discover($store->filesDir($id));
            $final = $importer->run($disc, [
                'overwrite' => (bool) ($opts['overwrite'] ?? false),
                'upload_images' => (bool) ($opts['upload_images'] ?? true),
                'status' => $opts['status'] ?? 'published',
                'map_file' => $store->dir($id).'/images-map.json',
            ], $report);

            $counters = $final;
            $write('done', 'done', __(':created artikel baru, :updated diperbarui', ['created' => $final['created'], 'updated' => $final['updated']]));

            $user = ! empty($opts['user_id']) ? User::find($opts['user_id']) : null;
            $audit->log($user, 'import.blog', 'post', null, "{$final['created']} baru, {$final['updated']} diperbarui, {$final['images_done']} gambar");
        } catch (\Throwable $e) {
            report($e);
            $log[] = ['t' => gmdate('H:i:s'), 'level' => 'error', 'text' => __('Impor dibatalkan: :message', ['message' => $e->getMessage()])];
            $write('error', 'error', $e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
