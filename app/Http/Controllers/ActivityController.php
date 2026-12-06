<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends Controller
{
    public function index(Request $request): Response
    {
        $perPage = (int) $request->query('per_page', 10);
        $perPage = in_array($perPage, [5, 10], true) ? $perPage : 10;
        $query = AuditLog::query()->orderByDesc('id');

        if (($q = trim((string) $request->query('q', ''))) !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(fn ($w) => $w->where('user_name', 'like', $like)->orWhere('summary', 'like', $like)->orWhere('action', 'like', $like));
        }

        $page = $query->paginate($perPage)->withQueryString();

        return Inertia::render('Activity/Index', [
            'logs' => [
                'data' => $page->getCollection()->map(fn (AuditLog $a) => [
                    'id' => $a->id,
                    'user_name' => $a->user_name,
                    'action' => $a->action,
                    'entity' => $a->entity,
                    'entity_id' => $a->entity_id,
                    'summary' => $a->summary,
                    'created_at' => $a->created_at?->toIso8601String(),
                ])->all(),
                'total' => $page->total(),
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
            ],
            'filters' => ['q' => (string) $request->query('q', '')],
        ]);
    }
}
