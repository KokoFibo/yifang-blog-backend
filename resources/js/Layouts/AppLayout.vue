<script setup>
defineOptions({ inheritAttrs: false });

import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useFlashToast } from '@/composables/useFlashToast';
import { usePermission } from '@/composables/usePermission';
import { useBuild } from '@/composables/useBuild';
import { timeAgo } from '@/lib/format';

useFlashToast();

const page = usePage();
const { can, canAny } = usePermission();
const build = useBuild();

const user = computed(() => page.props.auth.user);
const frontendUrl = computed(() => page.props.app.frontendUrl);
const drawer = ref(false);
const userMenu = ref();

const groups = computed(() =>
    [
        {
            label: 'Utama',
            items: [
                { label: 'Dashboard', icon: 'pi-th-large', href: '/', exact: true },
                { label: 'Artikel', icon: 'pi-file-edit', href: '/posts' },
            ],
        },
        {
            label: 'Konten',
            items: [
                { label: 'Kategori', icon: 'pi-tags', href: '/categories', show: can('categories.manage') },
                { label: 'Media', icon: 'pi-images', href: '/media', show: canAny(['media.upload', 'media.manage']) },
            ],
        },
        {
            label: 'Administrasi',
            items: [
                { label: 'Pengguna', icon: 'pi-users', href: '/users', show: can('users.manage') },
                { label: 'Peran & Izin', icon: 'pi-shield', href: '/roles', show: can('roles.manage') },
                { label: 'Aktivitas', icon: 'pi-history', href: '/activity', show: can('audit.view') },
                { label: 'Impor Blog', icon: 'pi-cloud-upload', href: '/import', show: user.value.is_developer },
            ],
        },
    ]
        .map((g) => ({ ...g, items: g.items.filter((i) => i.show !== false) }))
        .filter((g) => g.items.length)
);

const isActive = (item) => {
    const path = page.url.split('?')[0];
    return item.exact ? path === item.href : path === item.href || path.startsWith(item.href + '/');
};

const menuItems = [
    { label: 'Profil saya', icon: 'pi pi-user', command: () => router.visit('/profile') },
    { label: 'Lihat situs', icon: 'pi pi-external-link', command: () => window.open(frontendUrl.value, '_blank') },
    { separator: true },
    { label: 'Keluar', icon: 'pi pi-sign-out', command: () => router.post('/logout') },
];

const buildLabel = computed(() => {
    const s = build.state.value;
    if (s.state === 'building') return 'Membangun…';
    return 'Terbitkan situs';
});
const buildHint = computed(() => {
    const s = build.state.value;
    if (s.state === 'building') return 'Build situs sedang berjalan';
    if (s.state === 'error') return `Build terakhir gagal: ${s.message ?? ''}`;
    if (s.state === 'done' && s.finishedAt) return `Build terakhir selesai ${timeAgo(s.finishedAt)}`;
    return 'Bangun ulang situs agar perubahan tampil di web';
});
</script>

<template>
    <Toast position="top-right" />
    <ConfirmDialog />

    <div class="min-h-screen lg:pl-64">
        <!-- Sidebar desktop -->
        <aside class="fixed inset-y-0 left-0 z-40 hidden w-64 flex-col border-r border-slate-200/70 bg-white lg:flex">
            <div class="flex h-14 shrink-0 items-center gap-3 border-b border-slate-100 px-5">
                <span class="grid h-9 w-9 place-items-center rounded-xl bg-gradient-to-br from-[#d6332f] to-[#a32120] text-base font-extrabold text-white shadow-sm">Y</span>
                <div class="leading-tight">
                    <p class="text-[15px] font-extrabold text-slate-900">Yifang CMS</p>
                    <p class="text-[11px] font-medium text-slate-400">Panel konten</p>
                </div>
            </div>
            <nav class="thin-scroll flex-1 space-y-6 overflow-y-auto px-3 py-5">
                <div v-for="g in groups" :key="g.label">
                    <p class="section-title mb-2 px-3">{{ g.label }}</p>
                    <Link
                        v-for="item in g.items"
                        :key="item.href"
                        :href="item.href"
                        class="mb-0.5 flex items-center gap-3 rounded-xl px-3 py-2.5 text-[14px] font-semibold transition"
                        :class="isActive(item) ? 'bg-red-50 text-brand' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'"
                    >
                        <i class="pi text-[15px]" :class="item.icon" />
                        {{ item.label }}
                    </Link>
                </div>
            </nav>
            <div class="border-t border-slate-100 p-3">
                <a :href="frontendUrl" target="_blank" rel="noopener" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-semibold text-slate-500 transition hover:bg-slate-50 hover:text-slate-800">
                    <i class="pi pi-external-link text-[13px]" /> Lihat situs
                </a>
            </div>
        </aside>

        <!-- Sidebar mobile -->
        <Drawer v-model:visible="drawer" :show-close-icon="false" class="!w-72" :pt="{ header: { class: '!hidden' }, content: { class: '!p-0' } }">
            <div class="flex h-14 items-center gap-3 border-b border-slate-100 px-5">
                <span class="grid h-9 w-9 place-items-center rounded-xl bg-brand text-base font-extrabold text-white">Y</span>
                <p class="text-[15px] font-extrabold text-slate-900">Yifang CMS</p>
            </div>
            <nav class="space-y-6 px-3 py-5">
                <div v-for="g in groups" :key="g.label">
                    <p class="section-title mb-2 px-3">{{ g.label }}</p>
                    <Link
                        v-for="item in g.items"
                        :key="item.href"
                        :href="item.href"
                        class="mb-0.5 flex items-center gap-3 rounded-xl px-3 py-2.5 text-[14px] font-semibold"
                        :class="isActive(item) ? 'bg-red-50 text-brand' : 'text-slate-600'"
                        @click="drawer = false"
                    >
                        <i class="pi text-[15px]" :class="item.icon" />
                        {{ item.label }}
                    </Link>
                </div>
            </nav>
        </Drawer>

        <!-- Topbar -->
        <header class="sticky top-0 z-40 flex h-14 items-center gap-3 border-b border-slate-200/70 bg-white/85 px-4 backdrop-blur sm:px-6">
            <Button icon="pi pi-bars" text severity="secondary" class="lg:!hidden" aria-label="Menu" @click="drawer = true" />
            <div class="flex-1" />

            <Button
                v-if="can('site.rebuild') && build.state.value.enabled"
                :label="buildLabel"
                :icon="build.building.value ? 'pi pi-spin pi-spinner' : 'pi pi-cloud-upload'"
                :severity="build.state.value.state === 'error' ? 'danger' : 'secondary'"
                size="small"
                outlined
                :disabled="build.building.value"
                :loading="build.busy.value"
                v-tooltip.bottom="buildHint"
                @click="build.trigger"
            />

            <button class="flex items-center gap-2.5 rounded-xl py-1 pl-1 pr-2 transition hover:bg-slate-100" @click="(e) => userMenu.toggle(e)">
                <Avatar :label="user.initials" shape="circle" class="!bg-brand !text-white !font-bold" />
                <span class="hidden text-left leading-tight sm:block">
                    <span class="block max-w-[10rem] truncate text-[13px] font-bold text-slate-800">{{ user.name }}</span>
                    <span class="block text-[11px] font-medium text-slate-400">{{ user.role_name }}</span>
                </span>
                <i class="pi pi-angle-down text-xs text-slate-400" />
            </button>
            <Menu ref="userMenu" :model="menuItems" popup />
        </header>

        <main class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
            <slot />
        </main>
    </div>
</template>
