<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /** Tampilan root (resources/views/app.blade.php). */
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();

        return array_merge(parent::share($request), [
            'app' => [
                'name' => config('app.name'),
                'frontendUrl' => config('yifang.frontend.url'),
                'locale' => app()->getLocale(),
            ],
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'initials' => $user->initials(),
                    'role_slug' => $user->role->slug,
                    'role_name' => $user->role->displayName(),
                    'is_developer' => $user->isDeveloper(),
                    'permissions' => $user->permissionKeys(),
                ] : null,
            ],
            // Notifikasi (Toast PrimeVue) yang dikirim controller lewat ->with('toast', Toast::success(...))
            'flash' => fn () => [
                'toast' => $request->session()->get('toast'),
            ],
        ]);
    }
}
