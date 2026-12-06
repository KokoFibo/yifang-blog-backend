<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Services\AiException;
use App\Services\AiService;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiController extends Controller
{
    public function __construct(private AiService $ai, private AuditLogger $audit) {}

    public function translate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:600'],
            'body' => ['required', 'string', 'max:300000'],
            'image_alt' => ['nullable', 'string', 'max:300'],
            'categories' => ['array', 'max:8'],
            'categories.*' => ['string', 'max:60'],
        ]);

        try {
            $result = $this->ai->translateToMandarin([
                'title' => $data['title'],
                'description' => $data['description'] ?? '',
                'body' => $data['body'],
                'image_alt' => $data['image_alt'] ?? '',
                'categories' => array_values($data['categories'] ?? []),
            ]);
        } catch (AiException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }

        $this->audit->log($request->user(), 'ai.translate', 'post', null, $data['title']);

        return response()->json($result);
    }

    public function description(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:300'],
            'body' => ['required', 'string', 'max:300000'],
            'lang' => ['required', 'in:en,zh'],
            'category' => ['nullable', 'string', 'max:60'],
        ]);

        try {
            $text = $this->ai->suggestDescription($data['title'], $data['body'], $data['lang'], $data['category'] ?? '');
        } catch (AiException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }

        return response()->json(['description' => $text]);
    }

    public function category(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'source' => ['required', 'in:en,zh'],
            'target' => ['required', 'in:en,zh', 'different:source'],
        ]);

        try {
            $name = $this->ai->translateCategoryName($data['name'], $data['source'], $data['target']);
        } catch (AiException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }

        $this->audit->log($request->user(), 'ai.translate', 'category', null, $data['name']);

        return response()->json(['name' => $name]);
    }
}
