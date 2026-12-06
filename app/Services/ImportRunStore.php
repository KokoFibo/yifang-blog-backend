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
    private const MAX_IMAGE_BYTES = 12 * 1024 * 1024;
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
            throw new \RuntimeException(__('Ekstensi PHP "zip" belum aktif. Aktifkan extension=zip di php.ini.'));
        }

        $zip = new \ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException(__('File ZIP rusak atau tidak bisa dibuka.'));
        }
        if ($zip->numFiles > self::MAX_ENTRIES) {
            $zip->close();
            throw new \RuntimeException(__('ZIP berisi terlalu banyak file (maks :max).', ['max' => self::MAX_ENTRIES]));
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
                    throw new \RuntimeException(__('File ":name" di dalam ZIP terlalu besar.', ['name' => $file]));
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

    // ------------------------------------------------------------------ folder (unggahan per batch)

    /**
     * Simpan satu file dari unggahan folder ke files/folder/{path-relatif}.
     * Aturannya sama dengan extractZip: hanya .md dan gambar, tanpa path berbahaya, dengan batas ukuran.
     * File yang tidak relevan (bukan .md/gambar, file tersembunyi) diabaikan tanpa error.
     *
     * @return bool true bila file disimpan
     *
     * @throws \RuntimeException bila batas jumlah/ukuran terlampaui
     */
    public function storeFolderFile(string $id, string $relPath, \Illuminate\Http\UploadedFile $file): bool
    {
        $name = str_replace('\\', '/', $relPath);
        if ($name === '' || str_contains($name, "\0")) {
            return false;
        }
        $parts = array_values(array_filter(explode('/', $name), fn ($p) => $p !== '' && $p !== '.'));
        if (! $parts || in_array('..', $parts, true) || preg_match('/^[A-Za-z]:/', $parts[0])) {
            return false; // path berbahaya
        }
        $base = end($parts);
        if ($parts[0] === '__MACOSX' || str_starts_with($base, '.')) {
            return false;
        }

        $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
        $isMd = $ext === 'md';
        if (! $isMd && ! in_array($ext, BlogImporter::IMAGE_EXT, true)) {
            return false;
        }

        $size = (int) $file->getSize();
        if ($size > ($isMd ? self::MAX_MD_BYTES : self::MAX_IMAGE_BYTES)) {
            throw new \RuntimeException(__('File ":name" terlalu besar.', ['name' => $base]));
        }

        [$count, $bytes] = $this->usage($this->filesDir($id));
        if ($count >= self::MAX_ENTRIES) {
            throw new \RuntimeException(__('Terlalu banyak file (maks :max).', ['max' => self::MAX_ENTRIES]));
        }
        if ($bytes + $size > self::MAX_TOTAL_BYTES) {
            throw new \RuntimeException(__('Total ukuran file melebihi :max MB.', ['max' => self::MAX_TOTAL_BYTES / 1048576]));
        }

        $target = $this->filesDir($id).'/folder/'.implode('/', $parts);
        File::ensureDirectoryExists(dirname($target));
        $file->move(dirname($target), basename($target));

        return true;
    }

    /** @return array{0:int,1:int} jumlah file dan total byte di folder kerja */
    private function usage(string $dir): array
    {
        $count = 0;
        $bytes = 0;
        if (is_dir($dir)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile()) {
                    $count++;
                    $bytes += $f->getSize();
                }
            }
        }

        return [$count, $bytes];
    }

    // ------------------------------------------------------------------ proses latar belakang

    /** Jalankan "php artisan yifang:import-run {id}" di latar belakang (tanpa menunggu). */
    public function launch(string $id): void
    {
        $php = $this->phpExecutable();
        if (! $php) {
            throw new \RuntimeException(__('PHP CLI tidak ditemukan. Isi PHP_CLI_BINARY di .env dengan path php (mis. C:/php/php.exe).'));
        }
        $artisan = base_path('artisan');

        if (PHP_OS_FAMILY === 'Windows') {
            $cmd = 'start /B "" "'.$php.'" "'.$artisan.'" yifang:import-run '.$id.' > NUL 2>&1';
        } else {
            $cmd = 'nohup '.escapeshellarg($php).' '.escapeshellarg($artisan).' yifang:import-run '.escapeshellarg($id).' >/dev/null 2>&1 &';
        }

        $process = Process::fromShellCommandline($cmd, base_path(), $this->databaseEnvironment());
        $process->disableOutput();
        $process->setTimeout(20);
        $process->run(); // shell langsung kembali; impor berjalan sendiri
    }

    /**
     * Gunakan PHP CLI dari instalasi yang sama dengan web server. PHP-CGI/FPM tidak
     * boleh menjadi binary import karena tidak menerima argumen artisan.
     */
    private function phpExecutable(): ?string
    {
        $configured = trim((string) config('yifang.php_cli'));
        if ($configured !== '') {
            return $configured;
        }

        $sameInstall = rtrim(PHP_BINDIR, '/\\').DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'php.exe' : 'php');
        if (is_file($sameInstall)) {
            return $sameInstall;
        }

        return (new PhpExecutableFinder)->find(false) ?: null;
    }

    /**
     * Wariskan koneksi database yang sudah dipakai web server agar child process
     * tidak membaca kombinasi environment lain yang dapat menghasilkan error 2002.
     */
    private function databaseEnvironment(): array
    {
        $connection = (string) config('database.default');
        $database = config("database.connections.{$connection}", []);
        $environment = [];

        foreach ([
            'DB_CONNECTION' => $connection,
            'DB_URL' => $database['url'] ?? null,
            'DB_HOST' => $database['host'] ?? null,
            'DB_PORT' => $database['port'] ?? null,
            'DB_DATABASE' => $database['database'] ?? null,
            'DB_USERNAME' => $database['username'] ?? null,
            'DB_PASSWORD' => $database['password'] ?? null,
            'DB_SOCKET' => $database['unix_socket'] ?? null,
        ] as $key => $value) {
            if ($value !== null) {
                $environment[$key] = (string) $value;
            }
        }

        return $environment;
    }
}
