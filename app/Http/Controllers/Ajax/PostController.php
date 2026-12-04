<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Services\PostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PostController extends Controller
{
    /** Saran slug yang belum dipakai (menambahkan -2, -3, ... bila bentrok). */
    public function slug(Request $request, PostService $posts): JsonResponse
    {
        $data = $request->validate([
            'lang' => ['required', 'in:en,zh'],
            'base' => ['required', 'string', 'max:160'],
            'except_id' => ['nullable', 'integer'],
        ]);

        return response()->json($posts->suggestSlug($data['lang'], $data['base'], $data['except_id'] ?? null));
    }
}
