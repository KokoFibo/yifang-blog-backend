<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pemakaian: ->middleware('perm:posts.create') atau salah satu dari beberapa: 'perm:media.upload,media.manage'. */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (! $user || ! $user->hasAnyPermission($permissions)) {
            abort(403, __('Anda tidak punya izin untuk tindakan ini.'));
        }

        return $next($request);
    }
}
