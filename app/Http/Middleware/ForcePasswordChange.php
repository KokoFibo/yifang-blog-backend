<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Akun dengan "wajib ganti password" (akun baru / password diatur admin) hanya bisa membuka halaman ganti password. */
class ForcePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => __('Anda harus mengganti password terlebih dahulu.')], 403);
            }

            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
