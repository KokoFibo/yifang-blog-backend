<?php

namespace App\Http\Controllers;

use App\Services\AiService;
use App\Services\BuildService;
use App\Services\ImportRunStore;
use App\Services\MediaStorage;
use App\Services\PostService;
use App\Models\HeroSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DeveloperDashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware('developer');
    }

    public function __invoke(
        Request $request,
        PostService $posts,
        BuildService $build,
        MediaStorage $storage,
        AiService $ai,
        ImportRunStore $imports
    ): Response {
        $databaseOk = true;
        $databaseError = null;
        $stats = null;
        try {
            DB::connection()->getPdo();
            $stats = $posts->dashboardStats();
        } catch (\Throwable $e) {
            $databaseOk = false;
            $databaseError = $e->getMessage();
        }

        $storageDriver = $storage->driver();
        $s3Configured = filled(config('filesystems.disks.s3.bucket'))
            && filled(config('filesystems.disks.s3.key'))
            && filled(config('filesystems.disks.s3.secret'));
        $rebuildEnabled = $build->enabled();
        $imageLibrary = extension_loaded('imagick') ? 'Imagick' : (extension_loaded('gd') ? 'GD' : null);
        $storageWritable = is_writable(storage_path('app/private'));
        $diskFree = @disk_free_space(storage_path());
        $diskTotal = @disk_total_space(storage_path());
        $heroSchedules = [];
        $activeHero = null;
        if ($databaseOk && Schema::hasTable('hero_schedules')) {
            $heroSchedules = HeroSchedule::query()
                ->orderByDesc('start_at')
                ->limit(50)
                ->get()
                ->map(fn (HeroSchedule $schedule) => $schedule->toDto())
                ->all();
            $activeHero = HeroSchedule::query()->activeAt()->orderByDesc('start_at')->first()?->toDto();
        }

        $health = [
            ['key' => 'database', 'ok' => $databaseOk, 'value' => $databaseOk ? 'connected' : 'unavailable'],
            ['key' => 'storage', 'ok' => $storageWritable, 'value' => $storageWritable ? 'writable' : 'not_writable'],
            ['key' => 'zip', 'ok' => extension_loaded('zip'), 'value' => extension_loaded('zip') ? 'available' : 'missing'],
            ['key' => 'images', 'ok' => $imageLibrary !== null, 'value' => $imageLibrary ?? 'missing'],
            ['key' => 'rebuild', 'ok' => $rebuildEnabled, 'value' => $rebuildEnabled ? 'configured' : 'disabled'],
            ['key' => 'image_storage', 'ok' => $storageDriver === 'local' || $s3Configured, 'value' => $storageDriver === 's3' ? 's3' : 'local'],
        ];

        return Inertia::render('Developer/Index', [
            'developer' => [
                'app' => [
                    'environment' => app()->environment(),
                    'debug' => (bool) config('app.debug'),
                    'php_version' => PHP_VERSION,
                    'laravel_version' => app()->version(),
                    'timezone' => config('app.timezone'),
                    'locale' => app()->getLocale(),
                ],
                'database' => [
                    'ok' => $databaseOk,
                    'error' => $databaseError,
                    'driver' => config('database.default'),
                    'name' => config('database.connections.'.config('database.default').'.database'),
                ],
                'storage' => [
                    'driver' => $storageDriver,
                    'bucket' => config('filesystems.disks.s3.bucket'),
                    'region' => config('filesystems.disks.s3.region'),
                    'prefix' => $storage->prefix(),
                    'public_base_url' => $storage->publicBase(),
                    's3_configured' => $s3Configured,
                    'writable' => $storageWritable,
                    'disk_free' => is_float($diskFree) || is_int($diskFree) ? (int) $diskFree : null,
                    'disk_total' => is_float($diskTotal) || is_int($diskTotal) ? (int) $diskTotal : null,
                ],
                'frontend' => [
                    'url' => config('yifang.frontend.url'),
                    'api_token_configured' => filled(config('yifang.frontend.api_token')),
                    'rebuild_enabled' => $rebuildEnabled,
                    'rebuild_command_configured' => filled(config('yifang.frontend.rebuild_command')),
                    'build' => $build->status(),
                ],
                'ai' => [
                    'configured' => $ai->configured(),
                    'provider' => $ai->configured() ? $ai->provider() : null,
                ],
                'stats' => $stats,
                'import' => [
                    'latest' => $imports->latest(),
                    'running' => $imports->anyRunning(),
                ],
                'health' => $health,
            ],
            'hero_schedules' => $heroSchedules,
            'hero_active' => $activeHero,
        ]);
    }
}
