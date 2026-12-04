<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SlugHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'slug_history';

    protected $fillable = ['post_id', 'lang', 'old_slug'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
