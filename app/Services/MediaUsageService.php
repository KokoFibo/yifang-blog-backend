<?php

namespace App\Services;

use App\Models\Media;
use App\Models\Post;
use Illuminate\Support\Collection;

/** Menentukan pemakaian gambar oleh artikel dan menghapus file storage beserta variannya. */
class MediaUsageService
{
    public function __construct(private MediaStorage $storage) {}

    /** @return string[] */
    public function keys(Media $media): array
    {
        $keys = [$media->storage_key];
        foreach ((array) $media->variants as $variant) {
            if (! empty($variant['key'])) {
                $keys[] = $variant['key'];
            }
        }

        return array_values(array_unique(array_filter($keys)));
    }

    /** Hitung semua artikel, termasuk yang berada di Trash, agar restore tidak kehilangan gambar. */
    public function usageCount(Media $media, ?int $exceptPostId = null): int
    {
        $stem = preg_replace('/\.webp$/i', '', $media->storage_key);
        if (! $stem) {
            return 0;
        }

        $like = '%'.addcslashes($stem, '%_\\').'%';

        return Post::withTrashed()
            ->when($exceptPostId, fn ($query) => $query->where('id', '<>', $exceptPostId))
            ->where(function ($query) use ($like) {
                $query->where('body', 'like', $like)
                    ->orWhere('cover_url', 'like', $like)
                    ->orWhere('cover_srcset', 'like', $like)
                    ->orWhere('cover_og_url', 'like', $like)
                    ->orWhere('og_url', 'like', $like);
            })
            ->count();
    }

    /** @return Collection<int, Media> */
    public function referencedBy(Post $post): Collection
    {
        $content = implode("\n", array_filter([
            $post->body,
            $post->cover_url,
            $post->cover_srcset,
            $post->cover_og_url,
            $post->og_url,
        ]));

        return Media::withTrashed()->get()->filter(function (Media $media) use ($content): bool {
            $stem = preg_replace('/\.webp$/i', '', $media->storage_key);

            return $stem !== '' && str_contains($content, $stem);
        })->values();
    }

    /** @return string[] pesan kegagalan storage */
    public function purge(Media $media): array
    {
        $errors = [];
        foreach ($this->keys($media) as $key) {
            try {
                $this->storage->delete($key);
            } catch (\Throwable $e) {
                report($e);
                $errors[] = $key;
            }
        }

        if (! $errors) {
            $media->forceDelete();
        }

        return $errors;
    }
}
