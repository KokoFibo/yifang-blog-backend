<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $posts = DB::table('posts')
                ->whereNull('deleted_at')
                ->get(['id', 'translation_key', 'lang'])
                ->groupBy('translation_key');

            foreach ($posts as $translations) {
                $en = $translations->firstWhere('lang', 'en');
                $zh = $translations->firstWhere('lang', 'zh');
                if (! $en || ! $zh) {
                    continue;
                }

                $enCategories = $this->postCategories((int) $en->id);
                $zhCategories = $this->postCategories((int) $zh->id);

                foreach ($enCategories as $index => $enCategory) {
                    $zhCategory = $zhCategories[$index] ?? null;
                    if (! $zhCategory || $enCategory->id === $zhCategory->id) {
                        continue;
                    }

                    $left = DB::table('categories')->where('id', $enCategory->id)->first();
                    $right = DB::table('categories')->where('id', $zhCategory->id)->first();
                    if (! $left || ! $right) {
                        continue;
                    }

                    $pair = $this->mergeablePair($left, $right);
                    if (! $pair) {
                        continue;
                    }

                    [$target, $source, $nameEn, $nameZh] = $pair;
                    DB::table('categories')->where('id', $target->id)->update([
                        'name_en' => $nameEn,
                        'name_zh' => $nameZh,
                        'updated_at' => now(),
                    ]);

                    foreach (DB::table('post_categories')->where('category_id', $source->id)->get() as $pivot) {
                        $current = DB::table('post_categories')
                            ->where('post_id', $pivot->post_id)
                            ->where('category_id', $target->id)
                            ->first();

                        if ($current) {
                            DB::table('post_categories')
                                ->where('post_id', $pivot->post_id)
                                ->where('category_id', $target->id)
                                ->update(['position' => min((int) $current->position, (int) $pivot->position)]);
                        } else {
                            DB::table('post_categories')->insert([
                                'post_id' => $pivot->post_id,
                                'category_id' => $target->id,
                                'position' => $pivot->position,
                            ]);
                        }
                    }

                    DB::table('post_categories')->where('category_id', $source->id)->delete();
                    DB::table('categories')->where('id', $source->id)->delete();
                }
            }
        });
    }

    public function down(): void
    {
        // Data merge tidak dapat dipulihkan secara aman.
    }

    /** @return array<int, object> */
    private function postCategories(int $postId): array
    {
        return DB::table('post_categories')
            ->join('categories', 'categories.id', '=', 'post_categories.category_id')
            ->where('post_categories.post_id', $postId)
            ->orderBy('post_categories.position')
            ->orderBy('categories.id')
            ->get([
                'categories.id',
                'categories.slug',
                'categories.name_en',
                'categories.name_zh',
                'post_categories.position',
            ])
            ->values()
            ->all();
    }

    /** @return array{0:object,1:object,2:string,3:string}|null */
    private function mergeablePair(object $left, object $right): ?array
    {
        $leftEn = trim((string) ($left->name_en ?? ''));
        $leftZh = trim((string) ($left->name_zh ?? ''));
        $rightEn = trim((string) ($right->name_en ?? ''));
        $rightZh = trim((string) ($right->name_zh ?? ''));

        if ($leftEn !== '' && $rightZh !== '' && ($leftZh === '' || $leftZh === $rightZh) && $rightEn === '') {
            return [$left, $right, $leftEn, $rightZh];
        }
        if ($rightEn !== '' && $leftZh !== '' && ($rightZh === '' || $rightZh === $leftZh) && $leftEn === '') {
            return [$right, $left, $rightEn, $leftZh];
        }

        return null;
    }
};
