<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Media;
use App\Models\Post;
use App\Models\SlugHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PostService
{
    public function __construct(
        private CategoryService $categories,
        private ArticleFormatSynchronizer $formats,
        private MediaUsageService $mediaUsage
    ) {}

    /** Tanggal hari ini menurut zona waktu editor (WIB), untuk tanggal terbit/diperbarui. */
    public static function today(): string
    {
        return now('Asia/Jakarta')->format('Y-m-d');
    }

    /** @param array<string, mixed> $v data tervalidasi dari PostRequest */
    public function create(array $v, User $user): Post
    {
        return DB::transaction(function () use ($v, $user) {
            if (Post::where('lang', $v['lang'])->where('slug', $v['slug'])->exists()) {
                throw ValidationException::withMessages(['slug' => __('Slug sudah dipakai artikel lain')]);
            }
            // slug ini mungkin pernah dipakai artikel lain yang kemudian diganti: lepaskan dari riwayat redirect
            SlugHistory::where('lang', $v['lang'])->where('old_slug', $v['slug'])->delete();

            $key = $v['translation_key']
                ?: (preg_match('/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*$/', $v['slug']) ? $v['slug'] : 'zh-'.Str::lower(Str::random(8)));

            $post = Post::create($this->fields($v) + [
                'lang' => $v['lang'],
                'translation_key' => $key,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);
            $this->syncCategories($post, $v['tags']);
            $this->syncSiblingMeta($post, $user);

            return $post;
        });
    }

    /** @param array<string, mixed> $v */
    public function update(Post $post, array $v, User $user): Post
    {
        return DB::transaction(function () use ($post, $v, $user) {
            $renamed = $v['slug'] !== $post->slug;
            if ($renamed) {
                $taken = Post::where('lang', $post->lang)->where('slug', $v['slug'])->where('id', '<>', $post->id)->exists();
                if ($taken) {
                    throw ValidationException::withMessages(['slug' => __('Slug sudah dipakai artikel lain')]);
                }
                // URL lama -> redirect 301 ke slug baru; slug baru dilepas dari riwayat jika pernah dipakai
                SlugHistory::where('lang', $post->lang)->where('old_slug', $v['slug'])->delete();
                SlugHistory::firstOrCreate(['lang' => $post->lang, 'old_slug' => $post->slug], ['post_id' => $post->id]);
            }

            // Kunci pasangan: artikel EN yang kuncinya sama dengan slug-nya "membawa" pasangannya saat slug diganti
            $key = $v['translation_key'] ?: $post->translation_key;
            if ($renamed && $post->lang === 'en' && $post->translation_key === $post->slug) {
                Post::where('translation_key', $post->translation_key)->update(['translation_key' => $v['slug']]);
                $key = $v['slug'];
            }

            $publishing = $v['status'] === 'published';
            $today = self::today();
            $updatedDate = $post->status === 'published' && $publishing && $v['pub_date'] !== $today
                ? $today
                : $post->updated_date;

            $post->update($this->fields($v, $post) + [
                'translation_key' => $key,
                'updated_date' => $updatedDate,
                'updated_by' => $user->id,
            ]);
            $this->syncCategories($post, $v['tags']);
            $this->syncSiblingMeta($post, $user);

            return $post->refresh();
        });
    }

    /** Soft delete; slug dilepas agar bisa dipakai lagi. Data tetap ada di database. */
    public function delete(Post $post, ?User $user = null): void
    {
        DB::transaction(function () use ($post, $user) {
            $post->forceFill([
                'status' => 'draft',
                'slug' => mb_substr($post->slug, 0, 150).'~del'.$post->id,
                'updated_by' => $user?->id,
            ])->save();
            $post->delete();
        });
    }

    public function restore(Post $post, User $user): Post
    {
        return DB::transaction(function () use ($post, $user) {
            $base = preg_replace('/~del'.preg_quote((string) $post->id, '/').'$/', '', $post->slug) ?: $post->slug;
            $slug = $base;
            for ($i = 2; Post::withTrashed()->where('lang', $post->lang)->where('slug', $slug)->where('id', '<>', $post->id)->exists(); $i++) {
                $slug = "{$base}-{$i}";
            }

            $post->restore();
            $post->forceFill([
                'slug' => $slug,
                'status' => 'draft',
                'updated_by' => $user->id,
            ])->save();

            return $post->refresh();
        });
    }

    /**
     * Hapus artikel permanen dan hanya hapus gambar yang tidak dipakai artikel lain.
     *
     * @return array{images_deleted:int,images_shared:int,storage_errors:int}
     */
    public function purge(Post $post): array
    {
        $result = ['images_deleted' => 0, 'images_shared' => 0, 'storage_errors' => 0];

        foreach ($this->mediaUsage->referencedBy($post) as $media) {
            if ($this->mediaUsage->usageCount($media, $post->id) > 0) {
                $result['images_shared']++;
                continue;
            }

            $errors = $this->mediaUsage->purge($media);
            if ($errors) {
                $result['storage_errors']++;
            } else {
                $result['images_deleted']++;
            }
        }

        $post->categories()->detach();
        $post->forceDelete();

        return $result;
    }

    /** @return array{slug:string, changed:bool} */
    public function suggestSlug(string $lang, string $base, ?int $exceptId = null): array
    {
        $candidate = $base;
        for ($i = 2; $i < 200; $i++) {
            $q = Post::where('lang', $lang)->where('slug', $candidate);
            if ($exceptId) {
                $q->where('id', '<>', $exceptId);
            }
            if (! $q->exists()) {
                break;
            }
            $candidate = "{$base}-{$i}";
        }

        return ['slug' => $candidate, 'changed' => $candidate !== $base];
    }

    /** @param string[] $names */
    public function syncCategories(Post $post, array $names): void
    {
        $ids = $this->categories->resolveIds($post->lang, $names);
        $sync = [];
        foreach ($ids as $i => $id) {
            $sync[$id] = ['position' => $i];
        }
        $post->categories()->sync($sync);
    }

    /**
     * Samakan kategori, metadata gambar, dan format isi pada pasangan terjemahan.
     * Teks, judul, deskripsi, slug, status, dan tanggal terbit tetap independen.
     */
    private function syncSiblingMeta(Post $post, User $user): void
    {
        $sibling = Post::query()
            ->where('translation_key', $post->translation_key)
            ->where('lang', '<>', $post->lang)
            ->first();
        if (! $sibling) {
            return;
        }

        $imageFields = ['cover_url', 'cover_alt', 'cover_srcset', 'cover_og_url', 'og_url'];
        $imageChanged = false;
        foreach ($imageFields as $field) {
            if ($sibling->{$field} !== $post->{$field}) {
                $imageChanged = true;
                break;
            }
        }

        $desiredCategories = $post->categories()
            ->get()
            ->mapWithKeys(fn (Category $category) => [$category->id => ['position' => (int) $category->pivot->position]])
            ->all();
        $currentCategories = $sibling->categories()
            ->get()
            ->mapWithKeys(fn (Category $category) => [$category->id => ['position' => (int) $category->pivot->position]])
            ->all();
        ksort($desiredCategories);
        ksort($currentCategories);
        $categoriesChanged = $desiredCategories !== $currentCategories;

        $formatSync = $this->formats->sync((string) $post->body, (string) $sibling->body);
        if ($formatSync['warnings']) {
            Log::warning('Article formatting synchronization was partial.', [
                'source_post' => $post->id,
                'target_post' => $sibling->id,
                'warnings' => $formatSync['warnings'],
            ]);
        }
        $bodyChanged = $formatSync['changed'];
        if (! $imageChanged && ! $categoriesChanged && ! $bodyChanged) {
            return;
        }

        $sibling->forceFill([
            'body' => $formatSync['html'],
            'format' => $post->format,
            'cover_url' => $post->cover_url,
            'cover_alt' => $post->cover_alt,
            'cover_srcset' => $post->cover_srcset,
            'cover_og_url' => $post->cover_og_url,
            'og_url' => $post->og_url,
            'updated_by' => $user->id,
            'updated_date' => $sibling->status === 'published' ? self::today() : $sibling->updated_date,
        ])->save();

        if ($categoriesChanged) {
            $sibling->categories()->sync($desiredCategories);
        }
    }

    /** @return array<string, mixed> */
    public function dashboardStats(): array
    {
        $rows = Post::query()->selectRaw('status, lang, COUNT(*) AS n')->groupBy('status', 'lang')->get();
        $count = fn (?string $status, ?string $lang = null) => (int) $rows
            ->filter(fn ($r) => ($status === null || $r->status === $status) && ($lang === null || $r->lang === $lang))
            ->sum('n');

        $recent = Post::query()->with('updater:id,name')->orderByDesc('updated_at')->limit(8)
            ->get(['id', 'lang', 'slug', 'title', 'status', 'updated_at', 'updated_by']);

        return [
            'posts' => [
                'published' => $count('published'),
                'draft' => $count('draft'),
                'en' => $count(null, 'en'),
                'zh' => $count(null, 'zh'),
            ],
            'media' => Media::count(),
            'categories' => Category::count(),
            'users' => User::where('is_active', true)->count(),
            'recent' => $recent->map(fn (Post $p) => [
                'id' => $p->id,
                'lang' => $p->lang,
                'slug' => $p->slug,
                'title' => $p->title,
                'status' => $p->status,
                'updated_at' => $p->updated_at?->toIso8601String(),
                'editor' => $p->updater?->name,
            ])->all(),
        ];
    }

    /** Kolom artikel yang diisi dari form (tanpa lang, kunci terjemahan, dan penanda pengguna). */
    private function fields(array $v, ?Post $existing = null): array
    {
        $coverUrl = $v['cover_url'] ?? null;
        $coverOgUrl = $v['cover_og_url'] ?? null;
        $incomingOg = $v['og_url'] ?? null;
        $automaticOg = ! $existing
            || ! $existing->og_url
            || in_array($existing->og_url, array_filter([$existing->cover_og_url, $existing->cover_url]), true);
        $keepIncomingOg = $incomingOg !== null
            && (! $automaticOg || $incomingOg !== $existing?->og_url);

        return [
            'slug' => $v['slug'],
            'title' => $v['title'],
            'description' => $v['description'] ?? '',
            'body' => $v['body'],
            'format' => $v['format'],
            'status' => $v['status'],
            'pub_date' => $v['pub_date'],
            'author_name' => $v['author_name'],
            'cover_url' => $coverUrl,
            'cover_alt' => $v['cover_alt'] ?? null,
            'cover_srcset' => $v['cover_srcset'] ?? null,
            'cover_og_url' => $coverOgUrl,
            'og_url' => $keepIncomingOg ? $incomingOg : ($coverOgUrl ?: $coverUrl),
        ];
    }
}
