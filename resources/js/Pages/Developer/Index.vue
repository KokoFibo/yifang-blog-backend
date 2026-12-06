<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import { bytes, fmtDateTime, timeAgo } from '@/lib/format';
import { useI18n } from '@/lib/i18n';

const props = defineProps({
    developer: { type: Object, required: true },
});

const page = usePage();
const { t } = useI18n();
const frontendUrl = computed(() => page.props.app.frontendUrl);

const importState = computed(() => props.developer.import.latest?.state ?? 'idle');
const importCounters = computed(() => props.developer.import.latest?.counters ?? {});
const diskUsed = computed(() => {
    const free = props.developer.storage.disk_free;
    const total = props.developer.storage.disk_total;
    return free !== null && total ? total - free : null;
});
const diskPercent = computed(() => {
    if (!diskUsed.value || !props.developer.storage.disk_total) return 0;
    return Math.round((diskUsed.value / props.developer.storage.disk_total) * 100);
});
const warnings = computed(() => {
    const out = [];
    if (!props.developer.database.ok) out.push(t('Database connection is unavailable.'));
    if (!props.developer.storage.writable) out.push(t('Private storage is not writable.'));
    if (
        props.developer.storage.driver === 's3' &&
        !props.developer.storage.s3_configured
    ) {
        out.push(t('S3 is selected but AWS credentials or bucket are incomplete.'));
    }
    if (!props.developer.frontend.api_token_configured) {
        out.push(t('Frontend API token is not configured.'));
    }
    if (!props.developer.frontend.rebuild_command_configured) {
        out.push(t('Frontend rebuild command is not configured.'));
    }
    if (props.developer.app.debug && props.developer.app.environment === 'production') {
        out.push(t('Debug mode is enabled in production.'));
    }
    return out;
});

const healthLabel = (key) =>
    ({
        database: t('Database'),
        storage: t('Private storage'),
        zip: t('ZIP extension'),
        images: t('Image processing'),
        rebuild: t('Frontend rebuild'),
        image_storage: t('Image storage'),
    })[key] ?? key;

const healthValue = (value) =>
    ({
        connected: t('Healthy'),
        unavailable: t('Unavailable'),
        writable: t('Writable'),
        not_writable: t('Not writable'),
        available: t('Available'),
        missing: t('Missing'),
        configured: t('Configured'),
        disabled: t('Disabled'),
        s3: 'AWS S3',
        local: t('Local storage'),
    })[value] ?? value;

const stateLabel = (state) =>
    ({
        idle: t('Idle'),
        ready: t('Ready to import'),
        running: t('Running'),
        done: t('Completed'),
        error: t('Failed'),
        building: t('Building…'),
    })[state] ?? state;
</script>

<template>
    <Head :title="t('Developer Dashboard')" />

    <PageHeader
        :title="t('Developer Dashboard')"
        :subtitle="t('Runtime health, integrations, and import operations for developers.')"
    >
        <Tag :value="t('Developer only')" icon="pi pi-lock" severity="contrast" />
        <a :href="frontendUrl" target="_blank" rel="noopener">
            <Button :label="t('Open website')" icon="pi pi-external-link" severity="secondary" outlined />
        </a>
        <Link href="/import">
            <Button :label="t('Open importer')" icon="pi pi-cloud-upload" />
        </Link>
    </PageHeader>

    <Message v-if="warnings.length" severity="warn" :closable="false" class="mb-6">
        <p class="mb-2 font-semibold">{{ t('Configuration warnings') }}</p>
        <ul class="list-disc space-y-1 pl-5 text-[13px]">
            <li v-for="warning in warnings" :key="warning">{{ warning }}</li>
        </ul>
    </Message>

    <div v-if="developer.stats" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard :label="t('Published articles')" :value="developer.stats.posts.published" icon="pi-check-circle" tone="green" :hint="`${developer.stats.posts.en} ${t('English')} · ${developer.stats.posts.zh} ${t('Chinese')}`" />
        <StatCard :label="t('Draft')" :value="developer.stats.posts.draft" icon="pi-pencil" tone="amber" />
        <StatCard :label="t('Media library')" :value="developer.stats.media" icon="pi-images" tone="blue" :hint="`${developer.stats.categories} ${t('Categories')}`" />
        <StatCard :label="t('Active users')" :value="developer.stats.users" icon="pi-users" tone="violet" />
    </div>

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-[1.35fr_1fr]">
        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <p class="section-title">{{ t('Operations') }}</p>
                    <h2 class="mt-1 text-lg font-semibold text-slate-900">{{ t('Import center') }}</h2>
                </div>
                <Tag :value="developer.import.running ? t('Import running') : stateLabel(importState)" :severity="developer.import.running ? 'info' : importState === 'error' ? 'danger' : importState === 'done' ? 'success' : 'secondary'" rounded />
            </div>

            <div v-if="developer.import.latest" class="p-5">
                <div class="flex flex-wrap items-center gap-2">
                    <Tag :value="stateLabel(importState)" :severity="importState === 'error' ? 'danger' : importState === 'done' ? 'success' : 'info'" />
                    <code class="rounded-md bg-slate-100 px-2 py-1 text-[11px] text-slate-500">{{ developer.import.latest.run.slice(0, 8) }}</code>
                    <span v-if="developer.import.latest.finishedAt" class="text-xs text-slate-400">{{ timeAgo(developer.import.latest.finishedAt) }}</span>
                </div>
                <p class="mt-3 text-sm text-slate-600">{{ developer.import.latest.message || t('No status message.') }}</p>
                <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-xl bg-slate-50 p-3">
                        <p class="text-[11px] uppercase tracking-wide text-slate-400">{{ t('Articles') }}</p>
                        <p class="mt-1 text-lg font-semibold text-slate-800">{{ importCounters.posts_done ?? 0 }}/{{ importCounters.posts_total ?? 0 }}</p>
                    </div>
                    <div class="rounded-xl bg-slate-50 p-3">
                        <p class="text-[11px] uppercase tracking-wide text-slate-400">{{ t('Images') }}</p>
                        <p class="mt-1 text-lg font-semibold text-slate-800">{{ importCounters.images_done ?? 0 }}/{{ importCounters.images_total ?? 0 }}</p>
                    </div>
                    <div class="rounded-xl bg-slate-50 p-3">
                        <p class="text-[11px] uppercase tracking-wide text-slate-400">{{ t('Created') }}</p>
                        <p class="mt-1 text-lg font-semibold text-emerald-600">{{ importCounters.created ?? 0 }}</p>
                    </div>
                    <div class="rounded-xl bg-slate-50 p-3">
                        <p class="text-[11px] uppercase tracking-wide text-slate-400">{{ t('Failed') }}</p>
                        <p class="mt-1 text-lg font-semibold text-amber-600">{{ importCounters.images_failed ?? 0 }}</p>
                    </div>
                </div>
            </div>
            <div v-else class="px-5 py-10 text-center">
                <i class="pi pi-inbox mb-3 text-3xl text-slate-300" />
                <p class="text-sm text-slate-500">{{ t('No import history yet.') }}</p>
            </div>

            <div class="flex flex-wrap gap-2 border-t border-slate-100 bg-slate-50/60 px-5 py-4">
                <Link href="/import"><Button :label="t('Open importer')" icon="pi pi-cloud-upload" /></Link>
                <Link href="/posts"><Button :label="t('View articles')" icon="pi pi-file-edit" severity="secondary" outlined /></Link>
                <Link href="/media"><Button :label="t('View media')" icon="pi pi-images" severity="secondary" outlined /></Link>
            </div>
        </section>

        <section class="card">
            <div class="border-b border-slate-100 px-5 py-4">
                <p class="section-title">{{ t('Diagnostics') }}</p>
                <h2 class="mt-1 text-lg font-semibold text-slate-900">{{ t('System health') }}</h2>
            </div>
            <ul class="divide-y divide-slate-100">
                <li v-for="item in developer.health" :key="item.key" class="flex items-center justify-between gap-4 px-5 py-3">
                    <span class="flex items-center gap-2.5 text-sm text-slate-600">
                        <i class="pi text-xs" :class="item.ok ? 'pi-check-circle text-emerald-500' : 'pi-times-circle text-red-500'" />
                        {{ healthLabel(item.key) }}
                    </span>
                    <Tag :value="healthValue(item.value)" :severity="item.ok ? 'success' : 'danger'" rounded />
                </li>
            </ul>
        </section>
    </div>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-2">
        <section class="card card-pad">
            <div class="mb-4 flex items-center gap-3">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-slate-100 text-slate-500"><i class="pi pi-server" /></span>
                <div><p class="section-title">{{ t('Environment') }}</p><h2 class="font-semibold text-slate-900">{{ t('Runtime') }}</h2></div>
            </div>
            <dl class="space-y-3 text-sm">
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('Environment') }}</dt><dd class="font-mono text-xs text-slate-800">{{ developer.app.environment }}</dd></div>
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('Debug mode') }}</dt><dd><Tag :value="developer.app.debug ? t('Enabled') : t('Disabled')" :severity="developer.app.debug ? 'warn' : 'success'" rounded /></dd></div>
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">PHP</dt><dd class="font-mono text-xs text-slate-800">{{ developer.app.php_version }}</dd></div>
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">Laravel</dt><dd class="font-mono text-xs text-slate-800">{{ developer.app.laravel_version }}</dd></div>
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('Timezone') }}</dt><dd class="font-mono text-xs text-slate-800">{{ developer.app.timezone }}</dd></div>
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('Locale') }}</dt><dd class="font-mono text-xs text-slate-800">{{ developer.app.locale }}</dd></div>
            </dl>
        </section>

        <section class="card card-pad">
            <div class="mb-4 flex items-center gap-3">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-sky-50 text-sky-600"><i class="pi pi-database" /></span>
                <div><p class="section-title">{{ t('Database') }}</p><h2 class="font-semibold text-slate-900">{{ t('Connection') }}</h2></div>
            </div>
            <div class="flex items-center justify-between rounded-xl bg-slate-50 p-4">
                <span class="text-sm text-slate-600">{{ developer.database.ok ? t('Database connection is healthy.') : t('Database connection failed.') }}</span>
                <Tag :value="developer.database.ok ? t('Healthy') : t('Failed')" :severity="developer.database.ok ? 'success' : 'danger'" rounded />
            </div>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('Driver') }}</dt><dd class="font-mono text-xs text-slate-800">{{ developer.database.driver }}</dd></div>
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('Database name') }}</dt><dd class="font-mono text-xs text-slate-800">{{ developer.database.name }}</dd></div>
            </dl>
            <p v-if="developer.database.error" class="mt-4 rounded-lg bg-red-50 p-3 text-xs text-red-700">{{ developer.database.error }}</p>
        </section>

        <section class="card card-pad">
            <div class="mb-4 flex items-center gap-3">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-violet-50 text-violet-600"><i class="pi pi-images" /></span>
                <div><p class="section-title">{{ t('Storage') }}</p><h2 class="font-semibold text-slate-900">{{ t('Image storage') }}</h2></div>
            </div>
            <dl class="space-y-3 text-sm">
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('Driver') }}</dt><dd class="font-mono text-xs text-slate-800">{{ developer.storage.driver }}</dd></div>
                <div v-if="developer.storage.bucket" class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('Bucket') }}</dt><dd class="font-mono text-xs text-slate-800">{{ developer.storage.bucket }}</dd></div>
                <div v-if="developer.storage.region" class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('Region') }}</dt><dd class="font-mono text-xs text-slate-800">{{ developer.storage.region }}</dd></div>
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('Prefix') }}</dt><dd class="font-mono text-xs text-slate-800">{{ developer.storage.prefix }}</dd></div>
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('Public URL') }}</dt><dd class="max-w-[18rem] truncate font-mono text-xs text-slate-800" :title="developer.storage.public_base_url">{{ developer.storage.public_base_url }}</dd></div>
            </dl>
            <div v-if="developer.storage.disk_total" class="mt-5 rounded-xl bg-slate-50 p-4">
                <div class="flex items-center justify-between text-xs text-slate-500">
                    <span>{{ t('Server disk') }}</span>
                    <span>{{ bytes(diskUsed) }} / {{ bytes(developer.storage.disk_total) }}</span>
                </div>
                <ProgressBar :value="diskPercent" :show-value="false" class="mt-2" style="height: 6px" />
            </div>
        </section>

        <section class="card card-pad">
            <div class="mb-4 flex items-center gap-3">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-emerald-50 text-emerald-600"><i class="pi pi-link" /></span>
                <div><p class="section-title">{{ t('Integrations') }}</p><h2 class="font-semibold text-slate-900">{{ t('Frontend & AI') }}</h2></div>
            </div>
            <dl class="space-y-3 text-sm">
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('Frontend URL') }}</dt><dd class="max-w-[18rem] truncate font-mono text-xs text-slate-800" :title="developer.frontend.url">{{ developer.frontend.url }}</dd></div>
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('API token') }}</dt><dd><Tag :value="developer.frontend.api_token_configured ? t('Configured') : t('Missing')" :severity="developer.frontend.api_token_configured ? 'success' : 'danger'" rounded /></dd></div>
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('Rebuild command') }}</dt><dd><Tag :value="developer.frontend.rebuild_command_configured ? t('Configured') : t('Missing')" :severity="developer.frontend.rebuild_command_configured ? 'success' : 'warn'" rounded /></dd></div>
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('Build state') }}</dt><dd><Tag :value="stateLabel(developer.frontend.build.state)" severity="secondary" rounded /></dd></div>
                <div class="flex items-center justify-between gap-4"><dt class="text-slate-500">{{ t('AI provider') }}</dt><dd><Tag :value="developer.ai.configured ? developer.ai.provider : t('Disabled')" :severity="developer.ai.configured ? 'success' : 'secondary'" rounded /></dd></div>
            </dl>
            <p v-if="developer.frontend.build.finishedAt" class="mt-4 text-xs text-slate-400">{{ t('Last build') }}: {{ fmtDateTime(developer.frontend.build.finishedAt) }}</p>
        </section>
    </div>
</template>
