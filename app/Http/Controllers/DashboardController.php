<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\AiService;
use App\Services\BuildService;
use App\Services\MediaStorage;
use App\Services\PostService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, PostService $posts, AiService $ai, BuildService $build, MediaStorage $storage): Response
    {
        $user = $request->user();

        return Inertia::render('Dashboard', [
            'stats' => $posts->dashboardStats(),
            'activity' => $user->hasPermission('audit.view')
                ? AuditLog::orderByDesc('id')->limit(8)->get()->map(fn (AuditLog $a) => [
                    'id' => $a->id,
                    'user_name' => $a->user_name,
                    'action' => $a->action,
                    'summary' => $a->summary,
                    'created_at' => $a->created_at?->toIso8601String(),
                ])->all()
                : [],
            'system' => [
                'storage' => $storage->driver() === 's3' ? 'AWS S3' : __('Penyimpanan lokal'),
                'ai' => $ai->configured() ? ($ai->provider() === 'gemini' ? 'Gemini' : 'Claude') : null,
                'rebuild' => $build->enabled(),
            ],
        ]);
    }
}
