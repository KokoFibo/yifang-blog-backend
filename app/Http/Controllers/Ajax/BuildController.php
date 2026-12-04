<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\BuildService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BuildController extends Controller
{
    public function __construct(private BuildService $build) {}

    public function status(): JsonResponse
    {
        return response()->json(['enabled' => $this->build->enabled()] + $this->build->status());
    }

    public function trigger(Request $request, AuditLogger $audit): JsonResponse
    {
        $result = $this->build->trigger();
        if ($result['ok'] && empty($result['queued'])) {
            $audit->log($request->user(), 'site.rebuild', 'site');
        }

        return response()->json($result, $result['ok'] ? 200 : 422);
    }
}
