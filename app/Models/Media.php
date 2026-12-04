<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Media extends Model
{
    use SoftDeletes;

    protected $table = 'media';

    protected $fillable = [
        'storage_key', 'url', 'kind', 'alt', 'width', 'height', 'bytes_original', 'bytes_stored',
        'srcset', 'og_url', 'variants', 'created_by',
    ];

    protected function casts(): array
    {
        return ['variants' => 'array'];
    }

    /** Bentuk data untuk antarmuka. */
    public function toDto(): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'kind' => $this->kind,
            'alt' => $this->alt,
            'width' => $this->width,
            'height' => $this->height,
            'bytes_stored' => $this->bytes_stored,
            'bytes_original' => $this->bytes_original,
            'srcset' => $this->srcset,
            'og_url' => $this->og_url,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
