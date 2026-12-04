<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Support\Permissions;
use Illuminate\Database\Seeder;

/** Peran bawaan: Developer, Super Admin, Admin, Editor, Penulis. Aman dijalankan berulang. */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Permissions::systemRoles() as $role) {
            Role::updateOrCreate(
                ['slug' => $role['slug']],
                [
                    'name' => $role['name'],
                    'description' => $role['description'],
                    'permissions' => $role['permissions'],
                    'is_system' => true,
                ]
            );
        }
    }
}
