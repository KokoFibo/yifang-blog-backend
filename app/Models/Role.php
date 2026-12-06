<?php

namespace App\Models;

use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Lang;

class Role extends Model
{
    protected $fillable = ['slug', 'name', 'description', 'permissions', 'is_system'];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'is_system' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Developer dan Super Admin selalu memiliki semua izin. */
    public function isFullAccess(): bool
    {
        return in_array($this->slug, Permissions::FULL_ACCESS_ROLES, true);
    }

    /** @return string[] */
    public function effectivePermissions(): array
    {
        return $this->isFullAccess() ? Permissions::keys() : Permissions::sanitize($this->permissions ?? []);
    }

    public function displayName(): string
    {
        $key = "roles.{$this->slug}.name";

        return Lang::has($key) ? __($key) : $this->name;
    }

    public function displayDescription(): string
    {
        $key = "roles.{$this->slug}.description";

        return Lang::has($key) ? __($key) : (string) $this->description;
    }
}
