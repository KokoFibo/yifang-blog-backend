<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Category extends Model
{
    protected $fillable = ['slug', 'name_en', 'name_zh'];

    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'post_categories')->withPivot('position');
    }

    /** Nama dalam bahasa artikel; bila kosong memakai bahasa lain, lalu slug. */
    public function nameFor(string $lang): string
    {
        return ($lang === 'zh' ? ($this->name_zh ?: $this->name_en) : ($this->name_en ?: $this->name_zh)) ?: $this->slug;
    }
}
