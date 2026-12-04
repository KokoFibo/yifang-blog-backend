<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Akun Developer pertama. Hanya dibuat jika emailnya belum ada (password tidak ditimpa
 * saat seeder dijalankan ulang). Akun wajib mengganti password saat login pertama.
 */
class DeveloperSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::where('slug', 'developer')->firstOrFail();

        $email = (string) config('yifang.seed.developer_email');

        if (User::where('email', $email)->exists()) {
            return;
        }

        User::create([
            'name' => config('yifang.seed.developer_name'),
            'email' => $email,
            'password' => (string) config('yifang.seed.developer_password'), // di-hash oleh cast "hashed"
            'role_id' => $role->id,
            'is_active' => true,
            'must_change_password' => true,
        ]);
    }
}
