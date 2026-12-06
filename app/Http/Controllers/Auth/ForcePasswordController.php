<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Halaman wajib ganti password (akun baru, atau password diatur oleh admin / seeder). */
class ForcePasswordController extends Controller
{
    public function edit(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->must_change_password) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/ForceChangePassword');
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('Password saat ini salah.')]);
        }
        if ($data['current_password'] === $data['password']) {
            throw ValidationException::withMessages(['password' => __('Password baru harus berbeda dari password saat ini.')]);
        }

        $user->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
        Auth::logoutOtherDevices($data['password']);
        $audit->log($user, 'password.change', 'user', $user->id);

        return redirect()->route('dashboard')->with('toast', Toast::success('Password berhasil diganti.'));
    }
}
