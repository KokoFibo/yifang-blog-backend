<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
            'remember' => ['boolean'],
        ]);

        $emailKey = 'login:'.Str::lower($data['email']).'|'.$request->ip();
        $ipKey = 'login-ip:'.$request->ip();

        if (RateLimiter::tooManyAttempts($emailKey, 5) || RateLimiter::tooManyAttempts($ipKey, 30)) {
            $wait = max(RateLimiter::availableIn($emailKey), RateLimiter::availableIn($ipKey));
            throw ValidationException::withMessages([
                'email' => __('Terlalu banyak percobaan gagal. Coba lagi dalam :minutes menit.', ['minutes' => max(1, (int) ceil($wait / 60))]),
            ]);
        }

        $ok = Auth::attempt(
            ['email' => $data['email'], 'password' => $data['password'], 'is_active' => 1],
            (bool) ($data['remember'] ?? false)
        );

        if (! $ok) {
            RateLimiter::hit($emailKey, 900);
            RateLimiter::hit($ipKey, 900);
            // Pesan sengaja sama untuk email tak dikenal, password salah, atau akun nonaktif
            throw ValidationException::withMessages(['email' => __('Email atau password salah, atau akun dinonaktifkan.')]);
        }

        RateLimiter::clear($emailKey);
        $request->session()->regenerate();

        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();
        $audit->log($user, 'login', 'user', $user->id);

        return redirect()->intended(route('dashboard'))
            ->with('toast', Toast::success(__('Selamat datang kembali, :name.', ['name' => $user->name]), 'Berhasil masuk'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('toast', Toast::info('Anda telah keluar.', 'Sampai jumpa'));
    }
}
