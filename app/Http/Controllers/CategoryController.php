<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\AiService;
use App\Services\AuditLogger;
use App\Services\BuildService;
use App\Services\CategoryService;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function __construct(
        private CategoryService $categories,
        private AuditLogger $audit,
        private BuildService $build,
        private AiService $ai
    ) {}

    public function index(Request $request): Response
    {
        $rows = Category::query()->withCount('posts')->orderBy('name_en')->orderBy('name_zh')->get();

        return Inertia::render('Categories/Index', [
            'categories' => $rows->map(fn (Category $c) => [
                'id' => $c->id,
                'slug' => $c->slug,
                'name_en' => $c->name_en,
                'name_zh' => $c->name_zh,
                'posts_count' => $c->posts_count,
            ])->all(),
            'ai_available' => $request->user()->hasPermission('ai.use') && $this->ai->configured(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:60'],
            'name_zh' => ['required', 'string', 'max:60'],
        ], [
            'name_en.required' => __('English category name is required.'),
            'name_zh.required' => __('Chinese category name is required.'),
        ]);
        $category = $this->categories->create($data);
        $this->audit->log($request->user(), 'category.create', 'category', $category->id, $category->name_en ?: $category->name_zh);
        $this->queueRebuild();

        return back()->with('toast', Toast::success('Kategori ditambahkan.'));
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:60'],
            'name_zh' => ['required', 'string', 'max:60'],
        ], [
            'name_en.required' => __('English category name is required.'),
            'name_zh.required' => __('Chinese category name is required.'),
        ]);
        $this->categories->update($category, $data);
        $this->audit->log($request->user(), 'category.update', 'category', $category->id, $category->name_en ?: $category->name_zh);
        $this->queueRebuild();

        return back()->with('toast', Toast::success('Kategori diperbarui.'));
    }

    public function destroy(Request $request, Category $category): RedirectResponse
    {
        $name = $category->name_en ?: $category->name_zh;
        // Kategori yang masih dipakai artikel yang belum dihapus tidak boleh dihapus
        $inUse = $category->posts()->count();
        if ($inUse > 0) {
            return back()->with('toast', Toast::warn(__('Kategori ":name" masih dipakai :count artikel. Lepaskan dari artikel terlebih dahulu.', ['name' => $name, 'count' => $inUse]), 'Tidak bisa dihapus'));
        }

        $category->delete();
        $this->audit->log($request->user(), 'category.delete', 'category', $category->id, $name);
        $this->queueRebuild();

        return back()->with('toast', Toast::success('Kategori dihapus.'));
    }

    private function queueRebuild(): void
    {
        try {
            $this->build->trigger();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
