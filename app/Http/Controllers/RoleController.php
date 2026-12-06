<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Services\AuditLogger;
use App\Support\Permissions;
use App\Support\Text;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): Response
    {
        $roles = Role::query()->withCount('users')->orderBy('id')->get();

        return Inertia::render('Roles/Index', [
            'roles' => $roles->map(fn (Role $r) => [
                'id' => $r->id,
                'slug' => $r->slug,
                'name' => $r->displayName(),
                'description' => $r->displayDescription(),
                'is_system' => $r->is_system,
                'locked' => $r->isFullAccess(),
                'permissions' => $r->effectivePermissions(),
                'users_count' => $r->users_count,
            ])->all(),
            'permissions' => array_map(fn (array $p) => [
                ...$p,
                'group' => __($p['group']),
                'label' => __($p['label']),
            ], Permissions::all()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $base = Text::slugify($data['name'], 30) ?: 'peran';
        $slug = $base;
        for ($i = 2; Role::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        $role = Role::create([
            'slug' => $slug,
            'name' => $data['name'],
            'description' => $data['description'] ?? '',
            'permissions' => Permissions::sanitize($data['permissions'] ?? []),
            'is_system' => false,
        ]);
        $this->audit->log($request->user(), 'role.create', 'role', $role->id, $role->name);

        return back()->with('toast', Toast::success('Peran ditambahkan.'));
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        if ($role->isFullAccess()) {
            return back()->with('toast', Toast::warn('Peran Developer dan Super Admin selalu memiliki semua izin dan tidak bisa diubah.'));
        }

        $data = $this->validated($request, $role);
        $role->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? '',
            'permissions' => Permissions::sanitize($data['permissions'] ?? []),
        ]);
        $this->audit->log($request->user(), 'role.update', 'role', $role->id, $role->name);

        return back()->with('toast', Toast::success('Peran diperbarui.'));
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        if ($role->is_system) {
            return back()->with('toast', Toast::error('Peran bawaan tidak bisa dihapus.'));
        }
        if ($role->users()->exists()) {
            return back()->with('toast', Toast::warn('Peran masih dipakai pengguna. Pindahkan penggunanya terlebih dahulu.', 'Tidak bisa dihapus'));
        }

        $name = $role->name;
        $role->delete();
        $this->audit->log($request->user(), 'role.delete', 'role', $role->id, $name);

        return back()->with('toast', Toast::success('Peran dihapus.'));
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80', Rule::unique('roles', 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:250'],
            'permissions' => ['array'],
            'permissions.*' => ['string'],
        ], ['name.unique' => __('Nama peran sudah dipakai.')]);
    }
}
