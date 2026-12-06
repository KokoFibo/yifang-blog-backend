<?php

namespace App\Services;

use App\Models\Category;
use App\Support\Text;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    public function uniqueSlug(string $name): string
    {
        $base = Text::slugify($name, 60) ?: 'kategori-'.base_convert((string) time(), 10, 36);
        $slug = $base;
        for ($i = 2; Category::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** @param array{name_en?:?string, name_zh?:?string} $input */
    public function create(array $input): Category
    {
        [$en, $zh] = $this->names($input);
        $this->assertUnique($en, $zh, null);

        return Category::create([
            'slug' => $this->uniqueSlug($en ?: $zh),
            'name_en' => $en ?: null,
            'name_zh' => $zh ?: null,
        ]);
    }

    public function update(Category $category, array $input): Category
    {
        [$en, $zh] = $this->names($input);
        $this->assertUnique($en, $zh, $category->id);
        $category->update(['name_en' => $en ?: null, 'name_zh' => $zh ?: null]);

        return $category;
    }

    /**
     * Nama kategori (bahasa artikel) -> id. Nama yang belum ada dibuat otomatis. Urutan dipertahankan.
     *
     * @param  string[]  $names
     * @return int[]
     */
    public function resolveIds(string $lang, array $names): array
    {
        $col = $lang === 'zh' ? 'name_zh' : 'name_en';
        $ids = [];

        foreach ($names as $raw) {
            $name = Text::cleanName($raw);
            if ($name === '') {
                continue;
            }
            $category = Category::where($col, $name)->first()
                ?? Category::create(['slug' => $this->uniqueSlug($name), $col => $name]);
            if (! in_array($category->id, $ids, true)) {
                $ids[] = $category->id;
            }
        }

        return $ids;
    }

    private function names(array $input): array
    {
        $en = Text::cleanName($input['name_en'] ?? '');
        $zh = Text::cleanName($input['name_zh'] ?? '');
        if ($en === '' && $zh === '') {
            throw ValidationException::withMessages(['name_en' => __('Isi minimal satu nama kategori')]);
        }

        return [$en, $zh];
    }

    private function assertUnique(string $en, string $zh, ?int $exceptId): void
    {
        foreach ([['name_en', $en], ['name_zh', $zh]] as [$col, $val]) {
            if ($val === '') {
                continue;
            }
            $q = Category::where($col, $val);
            if ($exceptId) {
                $q->where('id', '<>', $exceptId);
            }
            if ($q->exists()) {
                throw ValidationException::withMessages([$col => __('Kategori ":name" sudah ada', ['name' => $val])]);
            }
        }
    }
}
