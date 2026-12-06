<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Services\AuditLogger;
use App\Services\ImageProcessor;
use App\Services\MediaStorage;
use App\Support\Text;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Endpoint JSON untuk perpustakaan media di editor artikel (dialog pilih/unggah gambar). */
class MediaController extends Controller
{
    public function index(Request $request, MediaStorage $storage): JsonResponse
    {
        $limit = min(60, max(1, (int) $request->query('limit', 24)));
        $offset = max(0, (int) $request->query('offset', 0));

        $query = Media::query()->orderByDesc('id');
        if (in_array($request->query('kind'), ['cover', 'inline', 'og'], true)) {
            $query->where('kind', $request->query('kind'));
        }
        if (($q = trim((string) $request->query('q', ''))) !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(fn ($w) => $w->where('storage_key', 'like', $like)->orWhere('alt', 'like', $like));
        }

        $total = (clone $query)->count();
        $items = $query->skip($offset)->take($limit)->get()->map(function (Media $m) use ($storage): array {
            $item = $m->toDto();
            $item['preview_url'] = $storage->signedUrl($item['url']);
            $item['preview_srcset'] = $storage->signedSrcset($item['srcset']);

            return $item;
        })->all();

        return response()->json(['items' => $items, 'total' => $total]);
    }

    public function store(Request $request, ImageProcessor $images, AuditLogger $audit, MediaStorage $storage): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:12288'],
            'kind' => ['required', 'in:cover,inline,og'],
            'slug' => ['nullable', 'string', 'max:160'],
            'alt' => ['nullable', 'string', 'max:250'],
            'context' => ['nullable', 'in:editor,media,hero'],
        ], [
            'file.max' => 'Ukuran file maksimal 12 MB',
            'file.required' => 'Pilih file gambar terlebih dahulu',
        ]);

        $input = (string) file_get_contents($request->file('file')->getRealPath());
        $alt = (string) ($data['alt'] ?? '');
        $base = Text::imageBaseName((string) ($data['slug'] ?? ''), $data['kind'], $alt);

        $context = $data['context'] ?? 'media';
        $targetWidth = match ($context) {
            'editor' => (int) config('yifang.media.editor_width'),
            'hero' => (int) config('yifang.media.hero_width'),
            default => null,
        };
        $result = $images->process($input, $base, $data['kind'], $alt, $request->user(), $targetWidth);
        $audit->log($request->user(), 'media.upload', 'media', $result['id'], $base);

        $result['preview_url'] = $storage->signedUrl($result['url'] ?? null);
        $result['preview_srcset'] = $storage->signedSrcset($result['srcset'] ?? null);

        return response()->json($result, 201);
    }
}
