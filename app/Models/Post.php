<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Post extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'lang', 'slug', 'translation_key', 'title', 'description', 'body', 'format', 'content_lang', 'status',
        'pub_date', 'updated_date', 'author_name', 'cover_url', 'cover_alt', 'cover_srcset', 'cover_og_url', 'og_url',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'pub_date' => 'date',
            'updated_date' => 'date',
        ];
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'post_categories')
            ->withPivot('position')
            ->orderByPivot('position')
            ->orderBy('categories.id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function slugHistory(): HasMany
    {
        return $this->hasMany(SlugHistory::class);
    }

    /** Artikel pasangan terjemahan (bahasa lain, kunci sama). */
    public function sibling(): ?Post
    {
        return static::query()
            ->where('translation_key', $this->translation_key)
            ->where('lang', '<>', $this->lang)
            ->first();
    }

    /** @return string[] nama kategori dalam bahasa artikel, urut sesuai posisi */
    public function tagNames(): array
    {
        return $this->categories->map(fn (Category $c) => $c->nameFor($this->lang))->values()->all();
    }
}
