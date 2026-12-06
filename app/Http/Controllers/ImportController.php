<?php

namespace App\Http\Controllers;

use App\Services\BlogImporter;
use App\Services\ImportRunStore;
use App\Services\MediaStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Impor Blog (khusus Developer): unggah ZIP/folder berisi artikel .md, gambar, atau keduanya,
 * lihat pratinjau, lalu jalankan impor di latar belakang dengan progres.
 */
class ImportController extends Controller
{
    public function __construct()
    {
        $this->middleware('developer');
    }

    public function index(ImportRunStore $store, MediaStorage $storage): Response
    {
        return Inertia::render('Import/Index', [
            'storage' => [
                'is_s3' => $storage->driver() === 's3',
                'label' => $storage->driver() === 's3' ? 'AWS S3' : __('Penyimpanan lokal (public/uploads)'),
                'base_url' => $storage->publicBase(),
            ],
            'latest' => $store->latest(),
            'zip_ready' => class_exists(\ZipArchive::class),
        ]);
    }

    /** Langkah 1: buat sesi impor kosong. Berkas ditambahkan lewat addZip/addFiles, lalu scan(). */
    public function begin(ImportRunStore $store): JsonResponse
    {
        return response()->json(['run' => $store->create()]);
    }

    /** Langkah 2a: tambahkan satu atau beberapa ZIP ke sesi. */
    public function addZip(Request $request, string $run, ImportRunStore $store): JsonResponse
    {
        $this->ensureReady($run, $store);
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:6'],
            'files.*' => ['file', 'extensions:zip', 'max:307200'],
        ], [
            'files.required' => __('Berkas tidak terkirim. Jika ukurannya besar, naikkan upload_max_filesize dan post_max_size di php.ini.'),
            'files.*.extensions' => __('Hanya file .zip yang diterima.'),
            'files.*.max' => __('Setiap ZIP maksimal 300 MB.'),
            'files.*.uploaded' => __('ZIP gagal diunggah. Periksa upload_max_filesize dan post_max_size di php.ini.'),
        ]);

        try {
            foreach ($request->file('files') as $zip) {
                $store->extractZip($zip->getRealPath(), $store->filesDir($run).'/zip-'.Str::lower(Str::random(6)));
            }
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Langkah 2b: tambahkan satu batch file dari folder. Browser mengirim paths[] (path relatif,
     * mis. "blog/en/judul.md") sejajar dengan files[]. Dikirim per batch kecil karena PHP
     * membatasi jumlah file per request (max_file_uploads, default 20).
     */
    public function addFiles(Request $request, string $run, ImportRunStore $store): JsonResponse
    {
        $this->ensureReady($run, $store);
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['file', 'max:12288'],
            'paths' => ['required', 'array'],
            'paths.*' => ['string', 'max:500'],
        ], [
            'files.required' => __('Berkas tidak terkirim. Periksa upload_max_filesize, post_max_size, dan max_file_uploads di php.ini.'),
            'files.*.max' => __('Ada file yang lebih dari 12 MB.'),
            'files.*.uploaded' => __('Ada file yang gagal diunggah. Periksa upload_max_filesize dan post_max_size di php.ini.'),
        ]);

        $files = array_values($request->file('files'));
        $paths = array_values($request->input('paths'));
        if (count($files) !== count($paths)) {
            return response()->json(['message' => __('Jumlah file dan path tidak sama.')], 422);
        }

        $saved = 0;
        try {
            foreach ($files as $i => $file) {
                $saved += $store->storeFolderFile($run, $paths[$i], $file) ? 1 : 0;
            }
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['saved' => $saved]);
    }

    /** Langkah 3: pindai artikel dan/atau gambar, kembalikan pratinjau. Belum menulis ke database/storage. */
    public function scan(string $run, ImportRunStore $store, BlogImporter $importer): JsonResponse
    {
        $this->ensureReady($run, $store);

        $disc = $importer->discover($store->filesDir($run));
        if (! $disc['items']['en'] && ! $disc['items']['zh'] && ! $disc['images']) {
            return response()->json([
                'message' => __('Tidak ada file yang bisa diimpor. Sertakan artikel .md di folder "en" atau "zh", atau gambar JPG/PNG/WebP/GIF/AVIF.'),
                'warnings' => array_slice($disc['warnings'], 0, 20),
            ], 422);
        }

        $plan = $importer->plan($disc, false);
        $storage = app(MediaStorage::class);

        return response()->json([
            'run' => $run,
            'counts' => $plan['counts'],
            'rows' => $plan['rows'],
            'warnings' => array_slice($disc['warnings'], 0, 50),
            'storage' => ['is_s3' => $storage->driver() === 's3', 'label' => $storage->driver() === 's3' ? 'AWS S3' : __('Penyimpanan lokal (public/uploads)')],
        ], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function ensureReady(string $run, ImportRunStore $store): void
    {
        abort_unless($store->exists($run), 404);
        abort_unless(($store->readStatus($run)['state'] ?? '') === 'ready', 409, __('Proses ini sudah dimulai. Unggah ulang file untuk impor baru.'));
    }

    public function start(Request $request, string $run, ImportRunStore $store): JsonResponse
    {
        abort_unless($store->exists($run), 404);

        $data = $request->validate([
            'overwrite' => ['boolean'],
            'upload_images' => ['boolean'],
            'status' => ['required', 'in:published,draft'],
        ]);

        $state = $store->readStatus($run)['state'] ?? '';
        if ($state !== 'ready') {
            return response()->json(['message' => __('Proses ini sudah pernah dimulai. Unggah ulang file untuk impor baru.')], 409);
        }
        if ($store->anyRunning()) {
            return response()->json(['message' => __('Masih ada impor lain yang berjalan. Tunggu sampai selesai.')], 409);
        }

        $store->writeOptions($run, [
            'overwrite' => (bool) ($data['overwrite'] ?? false),
            'upload_images' => (bool) ($data['upload_images'] ?? true),
            'status' => $data['status'],
            'user_id' => $request->user()->id,
            'locale' => app()->getLocale(),
        ]);
        $store->writeStatus($run, ['state' => 'running', 'stage' => 'scan', 'counters' => [], 'log' => [], 'startedAt' => gmdate('c'), 'message' => __('Memulai…')]);

        try {
            $store->launch($run);
        } catch (\Throwable $e) {
            $store->writeStatus($run, ['state' => 'error', 'stage' => 'error', 'counters' => [], 'log' => [], 'message' => $e->getMessage(), 'finishedAt' => gmdate('c')]);

            return response()->json(['message' => $e->getMessage()], 500);
        }

        return response()->json(['ok' => true]);
    }

    public function status(string $run, ImportRunStore $store): JsonResponse
    {
        abort_unless($store->exists($run), 404);

        return response()->json($store->readStatus($run), 200, [], JSON_INVALID_UTF8_SUBSTITUTE)->header('Cache-Control', 'no-store');
    }
}
