<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Models\Post;
use App\Services\AuditLogger;
use App\Services\MediaStorage;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MediaController extends Controller
{
    public function __construct(private MediaStorage $storage, private AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $perPage = (int) $request->query('per_page', 10);
        $perPage = in_array($perPage, [5, 10], true) ? $perPage : 10;
        $query = Media::query()->orderByDesc('id');

        if (in_array($request->query('kind'), ['cover', 'inline', 'og'], true)) {
            $query->where('kind', $request->query('kind'));
        }
        if (($q = trim((string) $request->query('q', ''))) !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(fn ($w) => $w->where('storage_key', 'like', $like)->orWhere('alt', 'like', $like));
        }

        $page = $query->paginate($perPage)->withQueryString();

        return Inertia::render('Media/Index', [
            'media' => [
                'data' => $page->getCollection()->map(fn (Media $m) => $m->toDto() + ['usage' => $this->usage($m)])->all(),
                'total' => $page->total(),
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
            ],
            'filters' => ['q' => (string) $request->query('q', ''), 'kind' => (string) $request->query('kind', '')],
            'can_manage' => $request->user()->hasPermission('media.manage'),
            'can_upload' => $request->user()->hasAnyPermission(['media.upload', 'media.manage']),
        ]);
    }

    public function update(Request $request, Media $media): RedirectResponse
    {
        $data = $request->validate(['alt' => ['nullable', 'string', 'max:250']]);
        $media->update(['alt' => $data['alt'] ?? null]);

        return back()->with('toast', Toast::success('Teks alternatif diperbarui.'));
    }

    public function destroy(Request $request, Media $media): RedirectResponse
    {
        $usage = $this->usage($media);
        if ($usage > 0 && ! $request->boolean('force')) {
            return back()->with('toast', Toast::warn(__('Gambar ini dipakai di :count artikel. Hapus paksa bila yakin.', ['count' => $usage]), 'Masih dipakai'));
        }

        foreach ($this->keys($media) as $key) {
            try {
                $this->storage->delete($key);
            } catch (\Throwable $e) {
                report($e); // file gagal dihapus tidak boleh menahan penghapusan catatan
            }
        }
        $media->delete();
        $this->audit->log($request->user(), 'media.delete', 'media', $media->id, $media->storage_key);

        return back()->with('toast', Toast::success('Gambar dihapus.'));
    }

    /** @return string[] kunci file utama + semua varian */
    private function keys(Media $media): array
    {
        $keys = [$media->storage_key];
        foreach ((array) $media->variants as $v) {
            if (! empty($v['key'])) {
                $keys[] = $v['key'];
            }
        }

        return array_values(array_unique($keys));
    }

    /** Jumlah artikel (belum dihapus) yang memakai gambar ini, termasuk variannya. */
    private function usage(Media $media): int
    {
        $stem = preg_replace('/\.webp$/', '', $media->storage_key);

        return Post::query()->where(function ($q) use ($stem) {
            $like = '%'.addcslashes($stem, '%_\\').'%';
            $q->where('body', 'like', $like)
                ->orWhere('cover_url', 'like', $like)
                ->orWhere('cover_og_url', 'like', $like)
                ->orWhere('og_url', 'like', $like);
        })->count();
    }
}
