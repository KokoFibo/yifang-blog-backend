<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Halaman khusus peran Developer (mis. Impor Blog). */
class EnsureDeveloper
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isDeveloper()) {
            abort(403, __('Halaman ini khusus Developer.'));
        }

        return $next($request);
    }
}
