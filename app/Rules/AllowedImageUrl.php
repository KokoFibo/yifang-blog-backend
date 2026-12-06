<?php

namespace App\Rules;

use App\Services\MediaStorage;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** URL gambar harus berasal dari storage media ini atau gambar statis lama /images/blogs/. */
class AllowedImageUrl implements ValidationRule
{
    public function __construct(private string $label = 'Gambar') {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (! app(MediaStorage::class)->isAllowedImageUrl((string) $value)) {
            $fail(__(':label tidak valid', ['label' => $this->label]));
        }
    }
}
