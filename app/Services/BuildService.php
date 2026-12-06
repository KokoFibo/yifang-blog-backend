<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Memicu build ulang situs statis Astro (perintah di FRONTEND_REBUILD_CMD) dan membaca statusnya.
 * Skrip build menulis status ke FRONTEND_STATUS_FILE (JSON: state, startedAt, finishedAt, message)
 * dan mengulang build bila FRONTEND_QUEUE_FILE ada (lihat deploy/frontend-rebuild.sh.example).
 */
class BuildService
{
    private const STALE_SECONDS = 1800;

    public function enabled(): bool
    {
        return (bool) config('yifang.frontend.rebuild_enabled') && (string) config('yifang.frontend.rebuild_command') !== '';
    }

    /** @return array{state:string, startedAt?:string, finishedAt?:string, message?:string} */
    public function status(): array
    {
        $file = (string) config('yifang.frontend.status_file');
        if (! is_file($file)) {
            return ['state' => 'idle'];
        }

        $status = json_decode((string) file_get_contents($file), true);
        if (! is_array($status) || ! isset($status['state'])) {
            return ['state' => 'idle'];
        }

        // Status "building" yang terlalu lama dianggap macet (proses mati)
        if ($status['state'] === 'building' && isset($status['startedAt'])) {
            $started = strtotime((string) $status['startedAt']);
            if ($started && time() - $started > self::STALE_SECONDS) {
                return ['state' => 'error', 'message' => __('Build tidak selesai (timeout)')] + $status;
            }
        }

        return $status;
    }

    /** @return array{ok:bool, queued?:bool, message:string} */
    public function trigger(): array
    {
        if (! $this->enabled()) {
            return ['ok' => false, 'message' => __('Build ulang otomatis nonaktif (FRONTEND_REBUILD_CMD kosong atau REBUILD_ENABLED=false).')];
        }

        if (($this->status()['state'] ?? 'idle') === 'building') {
            // Skrip build akan mengulang bila file antrean ada
            $this->ensureDir((string) config('yifang.frontend.queue_file'));
            file_put_contents((string) config('yifang.frontend.queue_file'), '1');

            return ['ok' => true, 'queued' => true, 'message' => __('Build sedang berjalan; perubahan terbaru diantrekan.')];
        }

        $this->writeStatus(['state' => 'building', 'startedAt' => gmdate('c'), 'message' => __('Memulai build…')]);

        $process = Process::fromShellCommandline('nohup '.config('yifang.frontend.rebuild_command').' >/dev/null 2>&1 &');
        $process->setEnv([
            'FRONTEND_STATUS_FILE' => (string) config('yifang.frontend.status_file'),
            'FRONTEND_QUEUE_FILE' => (string) config('yifang.frontend.queue_file'),
        ]);
        $process->setTimeout(15);

        try {
            $process->run(); // shell langsung kembali; build berjalan di latar belakang
        } catch (\Throwable $e) {
            $this->writeStatus(['state' => 'error', 'finishedAt' => gmdate('c'), 'message' => __('Gagal menjalankan build: :message', ['message' => $e->getMessage()])]);

            return ['ok' => false, 'message' => __('Gagal menjalankan build: :message', ['message' => $e->getMessage()])];
        }

        return ['ok' => true, 'message' => __('Build dimulai. Situs akan diperbarui dalam beberapa saat.')];
    }

    private function writeStatus(array $status): void
    {
        $file = (string) config('yifang.frontend.status_file');
        $this->ensureDir($file);
        file_put_contents($file, json_encode($status, JSON_UNESCAPED_UNICODE));
    }

    private function ensureDir(string $file): void
    {
        File::ensureDirectoryExists(dirname($file));
    }
}
