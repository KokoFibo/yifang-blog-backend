<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HeroSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Schema;

class PublicHeroController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $now = now();
        if (! Schema::hasTable('hero_schedules')) {
            return response()->json(['schedule' => null, 'next_change_at' => null, 'server_time' => $now->toIso8601String()])
                ->header('Cache-Control', 'no-store, max-age=0')
                ->header('Access-Control-Allow-Origin', rtrim((string) config('yifang.frontend.url'), '/'));
        }

        $active = HeroSchedule::query()->activeAt($now)->orderByDesc('start_at')->first();
        $next = HeroSchedule::query()->where('start_at', '>', $now)->orderBy('start_at')->first();

        $payload = [
            'schedule' => $active?->toDto(),
            'next_change_at' => $active?->end_at?->toIso8601String() ?? $next?->start_at?->toIso8601String(),
            'server_time' => $now->toIso8601String(),
        ];

        return response()->json($payload)
            ->header('Cache-Control', 'no-store, max-age=0')
            ->header('Access-Control-Allow-Origin', rtrim((string) config('yifang.frontend.url'), '/'));
    }
}
