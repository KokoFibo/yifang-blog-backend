<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API publik untuk Astro: header "Authorization: Bearer <FRONTEND_API_TOKEN>". */
class VerifyFrontendToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('yifang.frontend.api_token');

        if ($expected === '') {
            return response()->json(['message' => 'FRONTEND_API_TOKEN belum diatur di server.'], 503);
        }

        $given = (string) ($request->bearerToken() ?? $request->header('X-Api-Token', ''));

        if (! hash_equals($expected, $given)) {
            return response()->json(['message' => 'Token tidak valid.'], 401);
        }

        return $next($request);
    }
}
