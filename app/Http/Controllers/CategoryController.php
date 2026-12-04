<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\AuditLogger;
use App\Services\CategoryService;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function __construct(private CategoryService $categories, private AuditLogger $audit) {}

    public function index(): Response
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
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name_en' => ['nullable', 'string', 'max:60'], 'name_zh' => ['nullable', 'string', 'max:60']]);
        $category = $this->categories->create($data);
        $this->audit->log($request->user(), 'category.create', 'category', $category->id, $category->name_en ?: $category->name_zh);

        return back()->with('toast', Toast::success('Kategori ditambahkan.'));
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $data = $request->validate(['name_en' => ['nullable', 'string', 'max:60'], 'name_zh' => ['nullable', 'string', 'max:60']]);
        $this->categories->update($category, $data);
        $this->audit->log($request->user(), 'category.update', 'category', $category->id, $category->name_en ?: $category->name_zh);

        return back()->with('toast', Toast::success('Kategori diperbarui.'));
    }

    public function destroy(Request $request, Category $category): RedirectResponse
    {
        $name = $category->name_en ?: $category->name_zh;
        // Kategori yang masih dipakai artikel yang belum dihapus tidak boleh dihapus
        $inUse = $category->posts()->count();
        if ($inUse > 0) {
            return back()->with('toast', Toast::warn("Kategori \"{$name}\" masih dipakai {$inUse} artikel. Lepaskan dari artikel terlebih dahulu.", 'Tidak bisa dihapus'));
        }

        $category->delete();
        $this->audit->log($request->user(), 'category.delete', 'category', $category->id, $name);

        return back()->with('toast', Toast::success('Kategori dihapus.'));
    }
}
