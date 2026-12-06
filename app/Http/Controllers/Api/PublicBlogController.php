<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Post;
use App\Models\SlugHistory;
use App\Services\MediaStorage;
use Illuminate\Http\JsonResponse;

/**
 * API baca-saja untuk Astro saat build dan SSR (dilindungi FRONTEND_API_TOKEN).
 * Hanya artikel berstatus "published" yang keluar.
 */
class PublicBlogController extends Controller
{
    public function __construct(private MediaStorage $media) {}

    public function posts(): JsonResponse
    {
        $posts = Post::query()
            ->where('status', 'published')
            ->with('categories')
            ->orderByDesc('pub_date')
            ->orderByDesc('id')
            ->get();

        $data = $posts->map(fn (Post $p) => [
            'id' => $p->id,
            'lang' => $p->lang,
            'slug' => $p->slug,
            'translation_key' => $p->translation_key,
            'title' => $p->title,
            'description' => $p->description,
            'body' => $this->media->signedHtml($p->body),
            'format' => $p->format,
            'content_lang' => $p->content_lang,
            'pub_date' => $p->pub_date?->format('Y-m-d'),
            'updated_date' => $p->updated_date?->format('Y-m-d'),
            'author_name' => $p->author_name,
            'cover_url' => $this->media->signedUrl($p->cover_url),
            'cover_alt' => $p->cover_alt,
            'cover_srcset' => $this->media->signedSrcset($p->cover_srcset),
            'cover_og_url' => $this->media->signedUrl($p->cover_og_url),
            'og_url' => $this->media->signedUrl($p->og_url),
            'tags' => $p->tagNames(),
            'categories' => $p->categories->map(fn (Category $c) => [
                'id' => $c->id,
                'slug' => $c->slug,
                'name_en' => $c->name_en,
                'name_zh' => $c->name_zh,
                'name' => $c->nameFor($p->lang),
            ])->values()->all(),
            'updated_at' => $p->updated_at?->toIso8601String(),
        ])->all();

        return response()->json(['count' => count($data), 'posts' => $data])
            ->header('Cache-Control', 'no-store');
    }

    /** Slug lama -> slug baru (untuk redirect 301). Hanya untuk artikel yang masih terbit. */
    public function redirects(): JsonResponse
    {
        $rows = SlugHistory::query()
            ->join('posts', 'posts.id', '=', 'slug_history.post_id')
            ->where('posts.status', 'published')
            ->whereNull('posts.deleted_at')
            ->get(['slug_history.lang as lang', 'slug_history.old_slug as old_slug', 'posts.slug as new_slug']);

        return response()->json(['redirects' => $rows->map(fn ($r) => [
            'lang' => $r->lang,
            'old_slug' => $r->old_slug,
            'new_slug' => $r->new_slug,
        ])->all()])->header('Cache-Control', 'no-store');
    }
}
