<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Toast;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Lupa & atur ulang password lewat email. Tidak ada pendaftaran mandiri: akun hanya dibuat dari dalam sistem. */
class PasswordResetController extends Controller
{
    public function forgot(): Response
    {
        return Inertia::render('Auth/ForgotPassword', ['sent' => session('reset_link_sent', false)]);
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);

        $key = 'forgot:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => __('Terlalu banyak permintaan. Coba lagi dalam :minutes menit.', ['minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))]),
            ]);
        }
        RateLimiter::hit($key, 600);

        // Hanya akun aktif yang menerima email. Respons selalu sama agar email terdaftar tidak bisa ditebak.
        try {
            Password::sendResetLink(['email' => $data['email'], 'is_active' => 1]);
        } catch (\Throwable $e) {
            report($e);
        }

        return back()->with('reset_link_sent', true);
    }

    public function resetForm(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $resetUser = null;
        $status = Password::reset(
            ['email' => $data['email'], 'password' => $data['password'], 'password_confirmation' => $request->input('password_confirmation'), 'token' => $data['token'], 'is_active' => 1],
            function (User $user, string $password) use (&$resetUser) {
                $user->forceFill([
                    'password' => $password,
                    'must_change_password' => false,
                    'remember_token' => Str::random(60),
                ])->save();
                $resetUser = $user;
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        $audit->log($resetUser, 'password.reset', 'user', $resetUser?->id);

        return redirect()->route('login')->with('toast', Toast::success('Password berhasil diubah. Silakan masuk dengan password baru.'));
    }
}
