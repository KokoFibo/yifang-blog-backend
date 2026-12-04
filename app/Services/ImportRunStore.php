<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Penyimpanan satu kali proses "Impor Blog": folder kerja di storage/app/private/imports/{uuid}
 *   files/        isi ZIP yang sudah diekstrak (hanya .md dan gambar)
 *   status.json   keadaan + progres + log (dibaca halaman lewat polling)
 *   options.json  pilihan yang dikirim saat memulai
 *   images-map.json  hasil unggah gambar (agar bisa dilanjutkan)
 */
class ImportRunStore
{
    private const MAX_ENTRIES = 3000;
    private const MAX_MD_BYTES = 5 * 1024 * 1024;
    private const MAX_IMAGE_BYTES = 30 * 1024 * 1024;
    private const MAX_TOTAL_BYTES = 400 * 1024 * 1024;
    private const KEEP_DAYS = 7;

    public function base(): string
    {
        return storage_path('app/private/imports');
    }

    public function validId(string $id): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id);
    }

    public function dir(string $id): string
    {
        abort_unless($this->validId($id), 404);

        return $this->base().'/'.$id;
    }

    public function filesDir(string $id): string
    {
        return $this->dir($id).'/files';
    }

    public function exists(string $id): bool
    {
        return $this->validId($id) && is_dir($this->dir($id));
    }

    public function create(): string
    {
        $this->cleanup();
        $id = (string) Str::uuid();
        File::ensureDirectoryExists($this->filesDir($id));
        $this->writeStatus($id, ['state' => 'ready', 'stage' => 'idle', 'counters' => [], 'log' => [], 'createdAt' => gmdate('c')]);

        return $id;
    }

    /** Hapus proses lama (> 7 hari) agar storage tidak menumpuk. */
    private function cleanup(): void
    {
        if (! is_dir($this->base())) {
            return;
        }
        foreach (glob($this->base().'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (filemtime($dir) < time() - self::KEEP_DAYS * 86400) {
                File::deleteDirectory($dir);
            }
        }
    }

    // ------------------------------------------------------------------ status

    public function readStatus(string $id): array
    {
        $file = $this->dir($id).'/status.json';
        for ($i = 0; $i < 3; $i++) { // pembacaan bisa bertepatan dengan penulisan
            $data = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
            if (is_array($data)) {
                return $data;
            }
            usleep(60_000);
        }

        return ['state' => 'running', 'stage' => 'idle', 'counters' => [], 'log' => []];
    }

    public function writeStatus(string $id, array $status): void
    {
        $file = $this->dir($id).'/status.json';
        $tmp = $file.'.tmp';
        file_put_contents($tmp, json_encode($status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX);
        if (! @rename($tmp, $file)) {
            file_put_contents($file, json_encode($status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX);
            @unlink($tmp);
        }
    }

    public function options(string $id): array
    {
        $file = $this->dir($id).'/options.json';

        return is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    }

    public function writeOptions(string $id, array $options): void
    {
        file_put_contents($this->dir($id).'/options.json', json_encode($options));
    }

    /** Proses terbaru (kurang dari 2 hari), untuk melanjutkan tampilan setelah halaman dimuat ulang. */
    public function latest(): ?array
    {
        if (! is_dir($this->base())) {
            return null;
        }
        $dirs = glob($this->base().'/*', GLOB_ONLYDIR) ?: [];
        usort($dirs, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        foreach ($dirs as $dir) {
            $id = basename($dir);
            if (! $this->validId($id) || filemtime($dir) < time() - 2 * 86400) {
                continue;
            }
            $status = $this->readStatus($id);
            if (($status['state'] ?? '') === 'ready') {
                continue; // diunggah tetapi tidak pernah dimulai
            }

            return ['run' => $id] + $status;
        }

        return null;
    }

    public function anyRunning(): bool
    {
        foreach (glob($this->base().'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $id = basename($dir);
            if ($this->validId($id) && ($this->readStatus($id)['state'] ?? '') === 'running' && filemtime($dir.'/status.json') > time() - 900) {
                return true; // status "running" yang tidak berubah > 15 menit dianggap macet
            }
        }

        return false;
    }

    // ------------------------------------------------------------------ ZIP

    /**
     * Ekstrak ZIP dengan aman: hanya .md dan gambar, tanpa path berbahaya (zip-slip), dengan batas ukuran.
     *
     * @return int jumlah file yang diekstrak
     */
    public function extractZip(string $zipPath, string $dest): int
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Ekstensi PHP "zip" belum aktif. Aktifkan extension=zip di php.ini.');
        }

        $zip = new \ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('File ZIP rusak atau tidak bisa dibuka.');
        }
        if ($zip->numFiles > self::MAX_ENTRIES) {
            $zip->close();
            throw new \RuntimeException('ZIP berisi terlalu banyak file (maks '.self::MAX_ENTRIES.').');
        }

        File::ensureDirectoryExists($dest);
        $total = 0;
        $written = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = str_replace('\\', '/', (string) $stat['name']);
            if ($name === '' || str_ends_with($name, '/') || str_contains($name, "\0")) {
                continue;
            }

            $parts = array_values(array_filter(explode('/', $name), fn ($p) => $p !== '' && $p !== '.'));
            if (! $parts || in_array('..', $parts, true) || preg_match('/^[A-Za-z]:/', $parts[0])) {
                continue; // path berbahaya
            }
            $file = end($parts);
            if ($parts[0] === '__MACOSX' || str_starts_with($file, '.')) {
                continue;
            }

            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $isMd = $ext === 'md';
            if (! $isMd && ! in_array($ext, BlogImporter::IMAGE_EXT, true)) {
                continue;
            }

            $target = $dest.'/'.implode('/', $parts);
            File::ensureDirectoryExists(dirname($target));

            $in = $zip->getStream($stat['name']);
            if (! $in) {
                continue;
            }
            $out = fopen($target, 'wb');
            $cap = $isMd ? self::MAX_MD_BYTES : self::MAX_IMAGE_BYTES;
            $bytes = 0;
            while (! feof($in)) {
                $buf = fread($in, 65536);
                if ($buf === false || $buf === '') {
                    break;
                }
                $bytes += strlen($buf);
                if ($bytes > $cap || $total + $bytes > self::MAX_TOTAL_BYTES) {
                    fclose($in);
                    fclose($out);
                    @unlink($target);
                    $zip->close();
                    throw new \RuntimeException("File \"{$file}\" di dalam ZIP terlalu besar.");
                }
                fwrite($out, $buf);
            }
            fclose($in);
            fclose($out);
            $total += $bytes;
            $written++;
        }

        $zip->close();

        return $written;
    }

    // ------------------------------------------------------------------ proses latar belakang

    /** Jalankan "php artisan yifang:import-run {id}" di latar belakang (tanpa menunggu). */
    public function launch(string $id): void
    {
        $php = config('yifang.php_cli') ?: (new PhpExecutableFinder)->find(false);
        if (! $php) {
            throw new \RuntimeException('PHP CLI tidak ditemukan. Isi PHP_CLI_BINARY di .env dengan path php (mis. C:/php/php.exe).');
        }
        $artisan = base_path('artisan');

        if (PHP_OS_FAMILY === 'Windows') {
            $cmd = 'start /B "" "'.$php.'" "'.$artisan.'" yifang:import-run '.$id.' > NUL 2>&1';
        } else {
            $cmd = 'nohup '.escapeshellarg($php).' '.escapeshellarg($artisan).' yifang:import-run '.escapeshellarg($id).' >/dev/null 2>&1 &';
        }

        $process = Process::fromShellCommandline($cmd, base_path());
        $process->setTimeout(20);
        $process->run(); // shell langsung kembali; impor berjalan sendiri
    }
}
