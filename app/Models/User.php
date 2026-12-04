<?php

namespace App\Models;

use App\Mail\ResetPasswordMail;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Mail;

class User extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password', 'role_id', 'is_active', 'must_change_password'];

    protected $hidden = ['password', 'remember_token'];

    private ?array $permissionCache = null;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'created_by');
    }

    /** @return string[] */
    public function permissionKeys(): array
    {
        return $this->permissionCache ??= $this->role->effectivePermissions();
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissionKeys(), true);
    }

    /** Salah satu izin cukup. */
    public function hasAnyPermission(array $permissions): bool
    {
        return (bool) array_intersect($permissions, $this->permissionKeys());
    }

    public function isDeveloper(): bool
    {
        return $this->role->slug === 'developer';
    }

    public function isSuperadmin(): bool
    {
        return $this->role->slug === 'superadmin';
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];

        return mb_strtoupper(implode('', array_map(fn ($p) => mb_substr($p, 0, 1), array_slice($parts, 0, 2))));
    }

    /** Email reset password memakai template buatan sendiri (bukan notifikasi bawaan Laravel). */
    public function sendPasswordResetNotification($token): void
    {
        Mail::to($this->email)->send(new ResetPasswordMail($this, (string) $token));
    }
}
