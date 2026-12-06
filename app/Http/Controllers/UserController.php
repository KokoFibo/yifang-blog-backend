<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Permissions;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengelolaan pengguna. Satu-satunya cara menambah akun (tidak ada halaman daftar).
 * Akun Developer hanya bisa dikelola Developer; akun Super Admin hanya oleh Super Admin atau Developer.
 */
class UserController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();

        $users = User::query()->with('role:id,slug,name')->orderBy('name')->get();

        return Inertia::render('Users/Index', [
            'users' => $users->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'is_active' => $u->is_active,
                'must_change_password' => $u->must_change_password,
                'role_id' => $u->role_id,
                'role_slug' => $u->role->slug,
                'role_name' => $u->role->displayName(),
                'last_login_at' => $u->last_login_at?->toIso8601String(),
                'created_at' => $u->created_at?->toIso8601String(),
                'is_self' => $u->id === $actor->id,
                'locked' => ! $this->canManage($actor, $u),
            ])->all(),
            'roles' => $this->assignableRoles($actor)->map(fn (Role $r) => [
                'id' => $r->id, 'slug' => $r->slug, 'name' => $r->displayName(), 'description' => $r->displayDescription(),
            ])->values()->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'role_id' => ['required', 'integer', Rule::in($this->assignableRoles($actor)->pluck('id')->all())],
            'password' => ['required', Password::defaults()],
            'must_change_password' => ['boolean'],
        ], ['role_id.in' => __('Peran tidak tersedia untuk Anda.'), 'email.unique' => __('Email sudah terdaftar.')]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'role_id' => $data['role_id'],
            'password' => $data['password'],
            'is_active' => true,
            'must_change_password' => (bool) ($data['must_change_password'] ?? true),
        ]);
        $this->audit->log($actor, 'user.create', 'user', $user->id, $user->email);

        return back()->with('toast', Toast::success(__('Pengguna :name ditambahkan.', ['name' => $user->name])));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->canManage($actor, $user), 403, __('Anda tidak boleh mengelola akun ini.'));

        $roleIds = $this->assignableRoles($actor)->pluck('id')->all();
        if ($user->id === $actor->id && ! in_array($user->role_id, $roleIds, true)) {
            $roleIds[] = $user->role_id; // peran sendiri hanya untuk lolos validasi; tetap tidak bisa diganti di bawah
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'role_id' => ['required', 'integer', Rule::in($roleIds)],
            'is_active' => ['required', 'boolean'],
        ], ['role_id.in' => __('Peran tidak tersedia untuk Anda.'), 'email.unique' => __('Email sudah terdaftar.')]);

        if ($user->id === $actor->id) {
            if ((int) $data['role_id'] !== $user->role_id) {
                throw ValidationException::withMessages(['role_id' => __('Anda tidak bisa mengubah peran akun sendiri.')]);
            }
            if (! $data['is_active']) {
                throw ValidationException::withMessages(['is_active' => __('Anda tidak bisa menonaktifkan akun sendiri.')]);
            }
        }

        $newRole = Role::findOrFail($data['role_id']);
        $losesFullAccess = $user->is_active && $user->role->isFullAccess()
            && (! $newRole->isFullAccess() || ! $data['is_active']);
        if ($losesFullAccess && $this->fullAccessCount($user->id) === 0) {
            throw ValidationException::withMessages(['role_id' => __('Harus tersisa minimal satu akun Developer/Super Admin yang aktif.')]);
        }

        $user->update($data);
        $this->audit->log($actor, 'user.update', 'user', $user->id, $user->email);

        return back()->with('toast', Toast::success('Data pengguna diperbarui.'));
    }

    /** Atur password sementara. Pengguna wajib menggantinya saat login berikutnya; semua sesinya keluar. */
    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->canManage($actor, $user), 403, __('Anda tidak boleh mengelola akun ini.'));

        $data = $request->validate(['password' => ['required', Password::defaults()]]);

        $user->forceFill([
            'password' => $data['password'],
            'must_change_password' => true,
            'remember_token' => \Illuminate\Support\Str::random(60),
        ])->save();
        $this->audit->log($actor, 'user.password_reset', 'user', $user->id, $user->email);

        return back()->with('toast', Toast::success(__('Password sementara untuk :name telah diatur.', ['name' => $user->name])));
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->canManage($actor, $user), 403, __('Anda tidak boleh mengelola akun ini.'));

        if ($user->id === $actor->id) {
            return back()->with('toast', Toast::error('Anda tidak bisa menghapus akun sendiri.'));
        }
        if ($user->is_active && $user->role->isFullAccess() && $this->fullAccessCount($user->id) === 0) {
            return back()->with('toast', Toast::error('Harus tersisa minimal satu akun Developer/Super Admin yang aktif.'));
        }

        $label = $user->email;
        $user->delete();
        $this->audit->log($actor, 'user.delete', 'user', $user->id, $label);

        return back()->with('toast', Toast::success('Pengguna dihapus.'));
    }

    // ----------------------------------------------------------------- aturan

    private function canManage(User $actor, User $target): bool
    {
        if ($actor->id === $target->id) {
            return true;
        }
        if ($actor->isDeveloper()) {
            return true;
        }

        return Permissions::roleLevel($actor->role->slug) > Permissions::roleLevel($target->role->slug);
    }

    /** Peran yang boleh diberikan oleh pelaku. */
    private function assignableRoles(User $actor)
    {
        $actorLevel = Permissions::roleLevel($actor->role->slug);

        return Role::orderBy('id')->get()->filter(function (Role $r) use ($actor, $actorLevel) {
            $roleLevel = Permissions::roleLevel($r->slug);

            return $actor->isDeveloper() ? $roleLevel <= 5 : $roleLevel < $actorLevel;
        });
    }

    private function fullAccessCount(int $exceptId): int
    {
        return User::where('is_active', true)
            ->where('id', '<>', $exceptId)
            ->whereHas('role', fn ($q) => $q->whereIn('slug', \App\Support\Permissions::FULL_ACCESS_ROLES))
            ->count();
    }
}
