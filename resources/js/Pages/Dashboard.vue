<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import { usePermission } from '@/composables/usePermission';
import { actionIcon, actionLabel, timeAgo } from '@/lib/format';
import { useI18n } from '@/lib/i18n';

defineProps({
    stats: { type: Object, required: true },
    activity: { type: Array, default: () => [] },
    system: { type: Object, required: true },
});

const page = usePage();
const { can } = usePermission();
const { t } = useI18n();
const firstName = computed(() => (page.props.auth.user.name ?? '').split(' ')[0]);

const hour = new Date().getHours();
const greeting = computed(() => t(hour < 11 ? 'Good morning' : hour < 15 ? 'Good afternoon' : hour < 18 ? 'Good evening' : 'Good night'));
</script>

<template>
    <Head :title="t('Dashboard')" />

    <PageHeader :title="`${greeting}, ${firstName}`" :subtitle="t('Content and activity overview for Yifang.')">
        <Link v-if="can('posts.create')" href="/posts/create?lang=en"><Button :label="t('Write article')" icon="pi pi-plus" /></Link>
        <Link v-if="can('media.upload')" href="/media"><Button :label="t('Images')" icon="pi pi-images" severity="secondary" outlined /></Link>
    </PageHeader>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard :label="t('Published articles')" :value="stats.posts.published" icon="pi-check-circle" tone="green" :hint="`${stats.posts.en} ${t('English')} · ${stats.posts.zh} ${t('Chinese')}`" />
        <StatCard :label="t('Draft')" :value="stats.posts.draft" icon="pi-pencil" tone="amber" :hint="t('Awaiting publication')" />
        <StatCard :label="t('Images')" :value="stats.media" icon="pi-images" tone="blue" :hint="`${stats.categories} ${t('Categories')}`" />
        <StatCard :label="t('Active users')" :value="stats.users" icon="pi-users" tone="violet" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-[1.6fr_1fr]">
        <!-- Artikel terbaru -->
        <section class="card">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold text-slate-900">{{ t('Recently updated') }}</h2>
                <Link href="/posts" class="link text-sm">{{ t('All articles') }}</Link>
            </div>
            <ul v-if="stats.recent.length" class="divide-y divide-slate-100">
                <li v-for="p in stats.recent" :key="p.id">
                    <Link :href="`/posts/${p.id}/edit`" class="flex items-center gap-4 px-5 py-3.5 transition hover:bg-slate-50">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-[11px] font-normal text-slate-500">{{ p.lang === 'zh' ? '中文' : 'EN' }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-[14px] font-semibold text-slate-800">{{ p.title || t('Untitled') }}</span>
                            <span class="block truncate text-xs text-slate-400">{{ p.editor ?? '—' }} · {{ timeAgo(p.updated_at) }}</span>
                        </span>
                        <Tag :value="p.status === 'published' ? t('Published') : t('Draft')" :severity="p.status === 'published' ? 'success' : 'warn'" rounded />
                    </Link>
                </li>
            </ul>
            <p v-else class="px-5 py-12 text-center text-sm text-slate-400">{{ t('No articles yet.') }}</p>
        </section>

        <div class="space-y-6">
            <!-- Status sistem -->
            <section class="card card-pad">
                <h2 class="mb-4 font-bold text-slate-900">{{ t('System status') }}</h2>
                <ul class="space-y-3 text-sm">
                    <li class="flex items-center justify-between">
                        <span class="flex items-center gap-2.5 text-slate-500"><i class="pi pi-database text-slate-400" /> {{ t('Image storage') }}</span>
                        <span class="font-semibold text-slate-800">{{ system.storage }}</span>
                    </li>
                    <li class="flex items-center justify-between">
                        <span class="flex items-center gap-2.5 text-slate-500"><i class="pi pi-sparkles text-slate-400" /> {{ t('AI features') }}</span>
                        <Tag :value="system.ai ?? t('Disabled')" :severity="system.ai ? 'success' : 'secondary'" rounded />
                    </li>
                    <li class="flex items-center justify-between">
                        <span class="flex items-center gap-2.5 text-slate-500"><i class="pi pi-cloud-upload text-slate-400" /> {{ t('Automatic site build') }}</span>
                        <Tag :value="system.rebuild ? t('Enabled') : t('Disabled')" :severity="system.rebuild ? 'success' : 'secondary'" rounded />
                    </li>
                </ul>
            </section>

            <!-- Aktivitas -->
            <section v-if="can('audit.view')" class="card">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <h2 class="font-bold text-slate-900">{{ t('Recent activity') }}</h2>
                    <Link href="/activity" class="link text-sm">{{ t('View all') }}</Link>
                </div>
                <ul v-if="activity.length" class="space-y-4 px-5 py-4">
                    <li v-for="a in activity" :key="a.id" class="flex gap-3">
                        <span class="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-full bg-slate-100 text-xs text-slate-500"><i class="pi" :class="actionIcon(a.action)" /></span>
                        <div class="min-w-0 text-sm">
                            <p class="text-slate-700"><strong class="font-semibold text-slate-900">{{ a.user_name ?? t('System') }}</strong> · {{ actionLabel(a.action) }}</p>
                            <p v-if="a.summary" class="truncate text-xs text-slate-400">{{ a.summary }}</p>
                            <p class="text-xs text-slate-400">{{ timeAgo(a.created_at) }}</p>
                        </div>
                    </li>
                </ul>
                <p v-else class="px-5 py-10 text-center text-sm text-slate-400">{{ t('No activity yet.') }}</p>
            </section>
        </div>
    </div>
</template>
