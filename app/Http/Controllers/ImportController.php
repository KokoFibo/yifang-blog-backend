<?php

namespace App\Http\Controllers;

use App\Services\BlogImporter;
use App\Services\ImportRunStore;
use App\Services\MediaStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Impor Blog (khusus Developer): unggah ZIP berisi file .md (folder en/ dan zh/) dan gambar,
 * lihat pratinjau, lalu jalankan impor di latar belakang dengan progres.
 */
class ImportController extends Controller
{
    public function index(ImportRunStore $store, MediaStorage $storage): Response
    {
        return Inertia::render('Import/Index', [
            'storage' => [
                'is_s3' => $storage->driver() === 's3',
                'label' => $storage->driver() === 's3' ? 'AWS S3' : 'Penyimpanan lokal (public/uploads)',
                'base_url' => $storage->publicBase(),
            ],
            'latest' => $store->latest(),
            'zip_ready' => class_exists(\ZipArchive::class),
        ]);
    }

    /** Terima ZIP, ekstrak, pindai, kembalikan pratinjau. Belum menulis ke database/storage. */
    public function upload(Request $request, ImportRunStore $store, BlogImporter $importer): JsonResponse
    {
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:6'],
            'files.*' => ['file', 'extensions:zip', 'max:307200'],
        ], [
            'files.required' => 'Berkas tidak terkirim. Jika ukurannya besar, naikkan upload_max_filesize dan post_max_size di php.ini.',
            'files.*.extensions' => 'Hanya file .zip yang diterima.',
            'files.*.max' => 'Setiap ZIP maksimal 300 MB.',
        ]);

        $id = $store->create();
        try {
            foreach ($request->file('files') as $i => $zip) {
                $store->extractZip($zip->getRealPath(), $store->filesDir($id).'/zip'.($i + 1));
            }
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $disc = $importer->discover($store->filesDir($id));
        if (! $disc['items']['en'] && ! $disc['items']['zh']) {
            return response()->json([
                'message' => 'Tidak ada artikel .md yang ditemukan. File .md harus berada di dalam folder bernama "en" atau "zh" (contoh: blog/en/judul.md).',
                'warnings' => array_slice($disc['warnings'], 0, 20),
            ], 422);
        }

        $plan = $importer->plan($disc, false);
        $storage = app(MediaStorage::class);

        return response()->json([
            'run' => $id,
            'counts' => $plan['counts'],
            'rows' => $plan['rows'],
            'warnings' => array_slice($disc['warnings'], 0, 50),
            'storage' => ['is_s3' => $storage->driver() === 's3', 'label' => $storage->driver() === 's3' ? 'AWS S3' : 'Penyimpanan lokal (public/uploads)'],
        ], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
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
            return response()->json(['message' => 'Proses ini sudah pernah dimulai. Unggah ulang file untuk impor baru.'], 409);
        }
        if ($store->anyRunning()) {
            return response()->json(['message' => 'Masih ada impor lain yang berjalan. Tunggu sampai selesai.'], 409);
        }

        $store->writeOptions($run, [
            'overwrite' => (bool) ($data['overwrite'] ?? false),
            'upload_images' => (bool) ($data['upload_images'] ?? true),
            'status' => $data['status'],
            'user_id' => $request->user()->id,
        ]);
        $store->writeStatus($run, ['state' => 'running', 'stage' => 'scan', 'counters' => [], 'log' => [], 'startedAt' => gmdate('c'), 'message' => 'Memulai…']);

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
