<?php

namespace App\Support;

/** Daftar izin dan peran bawaan (sama dengan aplikasi lama, ditambah peran Developer). */
final class Permissions
{
    /** Peran yang selalu memiliki semua izin dan tidak bisa diubah. */
    public const FULL_ACCESS_ROLES = ['developer', 'superadmin'];

    /** Urutan hierarki: peran dengan level lebih tinggi dapat mengelola level di bawahnya. */
    public const ROLE_LEVELS = [
        'developer' => 5,
        'superadmin' => 4,
        'admin' => 3,
        'editor' => 2,
        'author' => 1,
    ];

    public static function roleLevel(string $slug): int
    {
        return self::ROLE_LEVELS[$slug] ?? 1;
    }

    /** @return array<int, array{key:string, group:string, label:string}> */
    public static function all(): array
    {
        return [
            ['key' => 'posts.view_all', 'group' => 'Artikel', 'label' => 'Melihat semua artikel (bukan hanya milik sendiri)'],
            ['key' => 'posts.create', 'group' => 'Artikel', 'label' => 'Membuat artikel'],
            ['key' => 'posts.edit_own', 'group' => 'Artikel', 'label' => 'Mengedit artikel milik sendiri'],
            ['key' => 'posts.edit_all', 'group' => 'Artikel', 'label' => 'Mengedit artikel siapa saja'],
            ['key' => 'posts.publish', 'group' => 'Artikel', 'label' => 'Menerbitkan / membatalkan terbit'],
            ['key' => 'posts.delete', 'group' => 'Artikel', 'label' => 'Menghapus artikel'],
            ['key' => 'categories.manage', 'group' => 'Konten', 'label' => 'Mengelola kategori'],
            ['key' => 'media.upload', 'group' => 'Konten', 'label' => 'Mengunggah gambar'],
            ['key' => 'media.manage', 'group' => 'Konten', 'label' => 'Menghapus gambar di perpustakaan media'],
            ['key' => 'ai.use', 'group' => 'Konten', 'label' => 'Memakai fitur AI (terjemahan, deskripsi)'],
            ['key' => 'site.rebuild', 'group' => 'Situs', 'label' => 'Membangun ulang situs'],
            ['key' => 'audit.view', 'group' => 'Situs', 'label' => 'Melihat log aktivitas'],
            ['key' => 'users.manage', 'group' => 'Pengguna', 'label' => 'Mengelola pengguna'],
            ['key' => 'roles.manage', 'group' => 'Pengguna', 'label' => 'Mengelola peran dan izin'],
        ];
    }

    /** @return string[] */
    public static function keys(): array
    {
        return array_column(self::all(), 'key');
    }

    /** Hanya izin yang dikenal yang lolos. */
    public static function sanitize(mixed $list): array
    {
        return array_values(array_unique(array_intersect(is_array($list) ? $list : [], self::keys())));
    }

    /** @return array<int, array{slug:string, name:string, description:string, permissions:string[]}> */
    public static function systemRoles(): array
    {
        $all = self::keys();

        return [
            [
                'slug' => 'developer',
                'name' => 'Developer',
                'description' => 'Akses penuh tanpa batas, termasuk mengelola akun Super Admin dan Developer.',
                'permissions' => $all,
            ],
            [
                'slug' => 'superadmin',
                'name' => 'Super Admin',
                'description' => 'Akses penuh, termasuk pengguna dan peran.',
                'permissions' => $all,
            ],
            [
                'slug' => 'admin',
                'name' => 'Admin',
                'description' => 'Mengelola konten dan pengguna, tanpa mengubah peran.',
                'permissions' => array_values(array_diff($all, ['roles.manage'])),
            ],
            [
                'slug' => 'editor',
                'name' => 'Editor',
                'description' => 'Mengedit dan menerbitkan semua artikel, kategori, dan media.',
                'permissions' => [
                    'posts.view_all', 'posts.create', 'posts.edit_own', 'posts.edit_all', 'posts.publish', 'posts.delete',
                    'categories.manage', 'media.upload', 'media.manage', 'ai.use', 'site.rebuild',
                ],
            ],
            [
                'slug' => 'author',
                'name' => 'Penulis',
                'description' => 'Menulis dan mengedit artikel miliknya sendiri; terbit menunggu persetujuan editor.',
                'permissions' => ['posts.create', 'posts.edit_own', 'media.upload', 'ai.use'],
            ],
        ];
    }
}
