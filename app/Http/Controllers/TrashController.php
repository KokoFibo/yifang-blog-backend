<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MediaStorage;
use App\Services\MediaUsageService;
use App\Services\PostService;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TrashController extends Controller
{
    public function __construct(
        private PostService $posts,
        private MediaUsageService $mediaUsage,
        private MediaStorage $storage,
        private AuditLogger $audit
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $canArticles = $user->hasPermission('posts.delete');
        $canMedia = $user->hasPermission('media.manage');

        $articles = $canArticles
            ? Post::onlyTrashed()
                ->with('categories')
                ->where(function ($query) use ($user) {
                    if (! $user->hasPermission('posts.edit_all')) {
                        $query->where('created_by', $user->id);
                    }
                })
                ->orderByDesc('deleted_at')
                ->get()
                ->map(fn (Post $post) => [
                    'id' => $post->id,
                    'title' => $post->title,
                    'lang' => $post->lang,
                    'slug' => preg_replace('/~del'.$post->id.'$/', '', $post->slug),
                    'category' => $post->categories->first()?->nameFor($post->lang),
                    'cover_url' => $this->storage->signedUrl($post->cover_url),
                    'deleted_at' => $post->deleted_at?->toIso8601String(),
                ])
                ->all()
            : [];

        $images = $canMedia
            ? Media::onlyTrashed()
                ->orderByDesc('deleted_at')
                ->get()
                ->map(fn (Media $media) => [
                    'id' => $media->id,
                    'url' => $this->storage->signedUrl($media->url),
                    'storage_key' => $media->storage_key,
                    'alt' => $media->alt,
                    'kind' => $media->kind,
                    'usage' => $this->mediaUsage->usageCount($media),
                    'deleted_at' => $media->deleted_at?->toIso8601String(),
                ])
                ->all()
            : [];

        return Inertia::render('Trash/Index', [
            'articles' => $articles,
            'images' => $images,
            'abilities' => [
                'articles' => $canArticles,
                'media' => $canMedia,
                'permanent' => $user->isDeveloper() || $user->isSuperadmin(),
            ],
        ]);
    }

    public function restorePost(Request $request, int $post): RedirectResponse
    {
        $model = Post::onlyTrashed()->findOrFail($post);
        $this->authorizePost($request->user(), $model);
        $this->posts->restore($model, $request->user());
        $this->audit->log($request->user(), 'post.restore', 'post', $model->id, $model->title);

        return back()->with('toast', Toast::success('Artikel dipulihkan sebagai draft.'));
    }

    public function destroyPost(Request $request, int $post): RedirectResponse
    {
        $this->authorizePermanent($request->user());
        $model = Post::onlyTrashed()->findOrFail($post);
        $this->authorizePost($request->user(), $model);
        $title = $model->title;
        $result = $this->posts->purge($model);
        $this->audit->log($request->user(), 'post.purge', 'post', $post, $title);

        $message = __('Artikel dihapus permanen. :deleted gambar dihapus, :shared gambar bersama dipertahankan.', [
            'deleted' => $result['images_deleted'],
            'shared' => $result['images_shared'],
        ]);
        if ($result['storage_errors']) {
            $message .= ' '.__('Sebagian file storage gagal dihapus.');
        }

        return back()->with('toast', Toast::success($message));
    }

    public function restoreMedia(Request $request, int $media): RedirectResponse
    {
        $model = Media::onlyTrashed()->findOrFail($media);
        $model->restore();
        $this->audit->log($request->user(), 'media.restore', 'media', $model->id, $model->storage_key);

        return back()->with('toast', Toast::success('Gambar dipulihkan.'));
    }

    public function destroyMedia(Request $request, int $media): RedirectResponse
    {
        $this->authorizePermanent($request->user());
        $model = Media::onlyTrashed()->findOrFail($media);

        if ($this->mediaUsage->usageCount($model) > 0) {
            return back()->with('toast', Toast::warn(__('Gambar masih dipakai artikel dan tidak boleh dihapus permanen.'), 'Masih dipakai'));
        }

        $errors = $this->mediaUsage->purge($model);
        if ($errors) {
            return back()->with('toast', Toast::warn(__('Sebagian file gambar gagal dihapus dari storage.'), 'Gagal menghapus'));
        }

        $this->audit->log($request->user(), 'media.purge', 'media', $media, $model->storage_key);

        return back()->with('toast', Toast::success('Gambar dihapus permanen dari database dan storage.'));
    }

    private function authorizePost(User $user, Post $post): void
    {
        abort_unless(
            $user->hasPermission('posts.edit_all')
                || ($user->hasPermission('posts.edit_own') && $post->created_by === $user->id),
            403
        );
    }

    private function authorizePermanent(User $user): void
    {
        abort_unless($user->isDeveloper() || $user->isSuperadmin(), 403, __('Hanya Developer dan Super Admin yang dapat menghapus permanen.'));
    }
}
