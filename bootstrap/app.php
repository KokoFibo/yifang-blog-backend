<?php

use App\Http\Middleware\EnsureDeveloper;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventIndexing;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\VerifyFrontendToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(PreventIndexing::class);

        // Aplikasi berjalan di belakang nginx: percayai header X-Forwarded-*
        $middleware->trustProxies(at: array_filter(explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1'))));

        $middleware->web(append: [SetLocale::class, HandleInertiaRequests::class]);
        // Sesi lain otomatis keluar saat password berubah
        $middleware->authenticateSessions();

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'password.fresh' => ForcePasswordChange::class,
            'perm' => RequirePermission::class,
            'developer' => EnsureDeveloper::class,
            'frontend.token' => VerifyFrontendToken::class,
        ]);

        $middleware->redirectGuestsTo(fn (Request $request) => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            // Permintaan fetch/JSON biasa (bukan Inertia) tetap mendapat respons JSON bawaan
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return $response;
            }

            $status = $response->getStatusCode();

            if ($status === 419) {
                return back()->with('toast', [
                    'id' => uniqid('t', true),
                    'severity' => 'warn',
                    'summary' => __('Halaman kedaluwarsa'),
                    'detail' => __('Sesi formulir habis. Silakan coba lagi.'),
                ]);
            }

            if (in_array($status, [403, 404, 500, 503], true) && ! app()->environment('local', 'testing')) {
                return Inertia::render('Error', ['status' => $status])
                    ->toResponse($request)
                    ->setStatusCode($status);
            }

            return $response;
        });
    })
    ->create();
