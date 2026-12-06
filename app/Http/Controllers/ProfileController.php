<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Profile/Edit', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'role_name' => $user->role->name,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
            ],
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $user->update($data);
        $audit->log($user, 'profile.update', 'user', $user->id);

        return back()->with('toast', Toast::success('Profil diperbarui.'));
    }

    public function updatePassword(Request $request, AuditLogger $audit): RedirectResponse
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

        $user->forceFill(['password' => $data['password']])->save();
        Auth::logoutOtherDevices($data['password']); // sesi di perangkat lain otomatis keluar
        $audit->log($user, 'password.change', 'user', $user->id);

        return back()->with('toast', Toast::success('Password diganti. Sesi di perangkat lain telah dikeluarkan.'));
    }
}
