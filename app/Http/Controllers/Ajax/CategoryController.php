<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    /** Tambah kategori cepat dari editor artikel. */
    public function store(Request $request, CategoryService $categories, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['name_en' => ['nullable', 'string', 'max:60'], 'name_zh' => ['nullable', 'string', 'max:60']]);
        $category = $categories->create($data);
        $audit->log($request->user(), 'category.create', 'category', $category->id, $category->name_en ?: $category->name_zh);

        return response()->json($category->only(['id', 'slug', 'name_en', 'name_zh']), 201);
    }
}
