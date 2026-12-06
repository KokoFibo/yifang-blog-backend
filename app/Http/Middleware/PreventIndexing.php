<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pastikan seluruh domain backend tidak diindeks mesin pencari atau crawler AI. */
class PreventIndexing
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set(
            'X-Robots-Tag',
            'noindex, nofollow, noarchive, nosnippet, noimageindex, notranslate'
        );

        return $response;
    }
}
