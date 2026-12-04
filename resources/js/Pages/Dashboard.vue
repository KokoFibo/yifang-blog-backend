<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import { usePermission } from '@/composables/usePermission';
import { actionIcon, actionLabel, timeAgo } from '@/lib/format';

defineProps({
    stats: { type: Object, required: true },
    activity: { type: Array, default: () => [] },
    system: { type: Object, required: true },
});

const page = usePage();
const { can } = usePermission();
const firstName = computed(() => (page.props.auth.user.name ?? '').split(' ')[0]);

const hour = new Date().getHours();
const greeting = hour < 11 ? 'Selamat pagi' : hour < 15 ? 'Selamat siang' : hour < 18 ? 'Selamat sore' : 'Selamat malam';
</script>

<template>
    <Head title="Dashboard" />

    <PageHeader :title="`${greeting}, ${firstName}`" subtitle="Ringkasan konten dan aktivitas terbaru di Yifang.">
        <Link v-if="can('posts.create')" href="/posts/create?lang=en"><Button label="Tulis artikel" icon="pi pi-plus" /></Link>
        <Link v-if="can('media.upload')" href="/media"><Button label="Media" icon="pi pi-images" severity="secondary" outlined /></Link>
    </PageHeader>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard label="Artikel terbit" :value="stats.posts.published" icon="pi-check-circle" tone="green" :hint="`${stats.posts.en} Indonesia · ${stats.posts.zh} Mandarin (semua status)`" />
        <StatCard label="Draf" :value="stats.posts.draft" icon="pi-pencil" tone="amber" hint="Belum diterbitkan" />
        <StatCard label="Media" :value="stats.media" icon="pi-images" tone="blue" :hint="`${stats.categories} kategori`" />
        <StatCard label="Pengguna aktif" :value="stats.users" icon="pi-users" tone="violet" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-[1.6fr_1fr]">
        <!-- Artikel terbaru -->
        <section class="card">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold text-slate-900">Terakhir diperbarui</h2>
                <Link href="/posts" class="link text-sm">Semua artikel</Link>
            </div>
            <ul v-if="stats.recent.length" class="divide-y divide-slate-100">
                <li v-for="p in stats.recent" :key="p.id">
                    <Link :href="`/posts/${p.id}/edit`" class="flex items-center gap-4 px-5 py-3.5 transition hover:bg-slate-50">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-[11px] font-extrabold text-slate-500">{{ p.lang === 'zh' ? '中文' : 'ID' }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-[14px] font-semibold text-slate-800">{{ p.title || '(Tanpa judul)' }}</span>
                            <span class="block truncate text-xs text-slate-400">{{ p.editor ?? '—' }} · {{ timeAgo(p.updated_at) }}</span>
                        </span>
                        <Tag :value="p.status === 'published' ? 'Terbit' : 'Draf'" :severity="p.status === 'published' ? 'success' : 'warn'" rounded />
                    </Link>
                </li>
            </ul>
            <p v-else class="px-5 py-12 text-center text-sm text-slate-400">Belum ada artikel.</p>
        </section>

        <div class="space-y-6">
            <!-- Status sistem -->
            <section class="card card-pad">
                <h2 class="mb-4 font-bold text-slate-900">Status sistem</h2>
                <ul class="space-y-3 text-sm">
                    <li class="flex items-center justify-between">
                        <span class="flex items-center gap-2.5 text-slate-500"><i class="pi pi-database text-slate-400" /> Penyimpanan gambar</span>
                        <span class="font-semibold text-slate-800">{{ system.storage }}</span>
                    </li>
                    <li class="flex items-center justify-between">
                        <span class="flex items-center gap-2.5 text-slate-500"><i class="pi pi-sparkles text-slate-400" /> Fitur AI</span>
                        <Tag :value="system.ai ?? 'Nonaktif'" :severity="system.ai ? 'success' : 'secondary'" rounded />
                    </li>
                    <li class="flex items-center justify-between">
                        <span class="flex items-center gap-2.5 text-slate-500"><i class="pi pi-cloud-upload text-slate-400" /> Build situs otomatis</span>
                        <Tag :value="system.rebuild ? 'Aktif' : 'Nonaktif'" :severity="system.rebuild ? 'success' : 'secondary'" rounded />
                    </li>
                </ul>
            </section>

            <!-- Aktivitas -->
            <section v-if="can('audit.view')" class="card">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <h2 class="font-bold text-slate-900">Aktivitas terbaru</h2>
                    <Link href="/activity" class="link text-sm">Lihat semua</Link>
                </div>
                <ul v-if="activity.length" class="space-y-4 px-5 py-4">
                    <li v-for="a in activity" :key="a.id" class="flex gap-3">
                        <span class="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-full bg-slate-100 text-xs text-slate-500"><i class="pi" :class="actionIcon(a.action)" /></span>
                        <div class="min-w-0 text-sm">
                            <p class="text-slate-700"><strong class="font-semibold text-slate-900">{{ a.user_name ?? 'Sistem' }}</strong> · {{ actionLabel[a.action] ?? a.action }}</p>
                            <p v-if="a.summary" class="truncate text-xs text-slate-400">{{ a.summary }}</p>
                            <p class="text-xs text-slate-400">{{ timeAgo(a.created_at) }}</p>
                        </div>
                    </li>
                </ul>
                <p v-else class="px-5 py-10 text-center text-sm text-slate-400">Belum ada aktivitas.</p>
            </section>
        </div>
    </div>
</template>
