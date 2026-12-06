<script setup>
import { computed, reactive } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import MediaDialog from '@/Components/MediaDialog.vue';
import HeroSchedulePreview from '@/Components/HeroSchedulePreview.vue';
import { bytes, fmtDateTime, timeAgo } from '@/lib/format';
import { useI18n } from '@/lib/i18n';

const props = defineProps({
    developer: { type: Object, required: true },
    hero_schedules: { type: Array, default: () => [] },
    hero_active: { type: Object, default: null },
});

const page = usePage();
const confirm = useConfirm();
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

const heroDialog = reactive({ open: false, id: null });
const heroMedia = reactive({ open: false });
const heroForm = useForm({
    image_url: '',
    subtitle_en: '',
    subtitle_zh: '',
    text_color: '#ffffff',
    desktop_font_size: 56,
    tablet_font_size: 42,
    mobile_font_size: 28,
    font_weight: 'bold',
    text_align: 'center',
    vertical_position: 'center',
    max_width: 80,
    line_height: 120,
    letter_spacing: 0,
    outline_color: '#000000',
    outline_width: 0,
    shadow_enabled: true,
    shadow_intensity: 60,
    animation_type: 'fade-up',
    animation_duration: 800,
    animation_delay: 200,
    animation_easing: 'power2.out',
    image_focus: 'center',
    snow_enabled: false,
    start_at: '',
    end_at: '',
});

const toLocalInput = (iso) => {
    if (!iso) return '';
    const date = new Date(iso);
    const offset = date.getTimezoneOffset() * 60_000;
    return new Date(date.getTime() - offset).toISOString().slice(0, 16);
};

function openHeroCreate() {
    heroDialog.id = null;
    const start = new Date(Date.now() + 60 * 60 * 1000);
    const end = new Date(Date.now() + 24 * 60 * 60 * 1000);
    heroForm.defaults({
        image_url: '',
        subtitle_en: '',
        subtitle_zh: '',
        text_color: '#ffffff',
        desktop_font_size: 56,
        tablet_font_size: 42,
        mobile_font_size: 28,
        font_weight: 'bold',
        text_align: 'center',
        vertical_position: 'center',
        max_width: 80,
        line_height: 120,
        letter_spacing: 0,
        outline_color: '#000000',
        outline_width: 0,
        shadow_enabled: true,
        shadow_intensity: 60,
        animation_type: 'fade-up',
        animation_duration: 800,
        animation_delay: 200,
        animation_easing: 'power2.out',
        image_focus: 'center',
        snow_enabled: false,
        start_at: toLocalInput(start.toISOString()),
        end_at: toLocalInput(end.toISOString()),
    });
    heroForm.reset();
    heroForm.clearErrors();
    heroDialog.open = true;
}

function openHeroEdit(schedule) {
    heroDialog.id = schedule.id;
    heroForm.defaults({
        image_url: schedule.image_url,
        subtitle_en: schedule.subtitle_en ?? '',
        subtitle_zh: schedule.subtitle_zh ?? '',
        text_color: schedule.text_color ?? '#ffffff',
        desktop_font_size: schedule.desktop_font_size ?? 56,
        tablet_font_size: schedule.tablet_font_size ?? 42,
        mobile_font_size: schedule.mobile_font_size ?? 28,
        font_weight: schedule.font_weight ?? 'bold',
        text_align: schedule.text_align ?? 'center',
        vertical_position: schedule.vertical_position ?? 'center',
        max_width: schedule.max_width ?? 80,
        line_height: schedule.line_height ?? 120,
        letter_spacing: schedule.letter_spacing ?? 0,
        outline_color: schedule.outline_color ?? '#000000',
        outline_width: schedule.outline_width ?? 0,
        shadow_enabled: schedule.shadow_enabled ?? true,
        shadow_intensity: schedule.shadow_intensity ?? 60,
        animation_type: schedule.animation_type ?? 'fade-up',
        animation_duration: schedule.animation_duration ?? 800,
        animation_delay: schedule.animation_delay ?? 200,
        animation_easing: schedule.animation_easing ?? 'power2.out',
        image_focus: schedule.image_focus ?? 'center',
        snow_enabled: schedule.snow_enabled,
        start_at: schedule.start_local,
        end_at: schedule.end_local,
    });
    heroForm.reset();
    heroForm.clearErrors();
    heroDialog.open = true;
}

function saveHeroSchedule() {
    const options = { preserveScroll: true, onSuccess: () => (heroDialog.open = false) };
    if (heroDialog.id) heroForm.put(`/developer/hero/${heroDialog.id}`, options);
    else heroForm.post('/developer/hero', options);
}

function pickHeroImage(image) {
    heroForm.image_url = image.url;
    heroMedia.open = false;
}

function removeHeroSchedule(schedule) {
    confirm.require({
        header: t('Delete hero schedule?'),
        message: t('This schedule will be removed. The original hero remains unchanged outside other schedules.'),
        icon: 'pi pi-trash',
        rejectProps: { label: t('Cancel'), severity: 'secondary', outlined: true },
        acceptProps: { label: t('Delete'), severity: 'danger' },
        accept: () => router.delete(`/developer/hero/${schedule.id}`, { preserveScroll: true }),
    });
}

const scheduleStatus = (schedule) =>
    ({
        active: { label: t('Active'), severity: 'success' },
        upcoming: { label: t('Upcoming'), severity: 'info' },
        expired: { label: t('Expired'), severity: 'secondary' },
    })[schedule.status] ?? { label: schedule.status, severity: 'secondary' };

const heroFontWeights = computed(() => [
    { label: 'Regular', value: 'regular' },
    { label: 'Medium', value: 'medium' },
    { label: 'Bold', value: 'bold' },
    { label: 'Extra Bold', value: 'extrabold' },
]);
const heroAlignments = computed(() => [
    { label: t('Left'), value: 'left' },
    { label: t('Center'), value: 'center' },
    { label: t('Right'), value: 'right' },
]);
const heroVerticalPositions = computed(() => [
    { label: t('Top'), value: 'top' },
    { label: t('Center'), value: 'center' },
    { label: t('Bottom'), value: 'bottom' },
]);
const heroImageFocus = computed(() => [
    { label: t('Top'), value: 'top' },
    { label: t('Center'), value: 'center' },
    { label: t('Bottom'), value: 'bottom' },
]);
const heroAnimations = computed(() => [
    { label: t('No animation'), value: 'none' },
    { label: t('Fade in'), value: 'fade-in' },
    { label: t('Fade up'), value: 'fade-up' },
    { label: t('Fade down'), value: 'fade-down' },
    { label: t('Slide from left'), value: 'slide-left' },
    { label: t('Slide from right'), value: 'slide-right' },
    { label: t('Zoom in'), value: 'zoom-in' },
    { label: t('Blur reveal'), value: 'blur-reveal' },
    { label: t('Typewriter'), value: 'typewriter' },
    { label: t('Word reveal'), value: 'word-reveal' },
]);
const heroEasings = computed(() => [
    { label: t('Smooth'), value: 'power1.out' },
    { label: t('Ease out'), value: 'power2.out' },
    { label: t('Strong ease out'), value: 'power3.out' },
    { label: t('Back easing'), value: 'back.out(1.4)' },
    { label: t('Elastic'), value: 'elastic.out(1,0.5)' },
    { label: t('Linear'), value: 'none' },
]);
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

    <section class="card mt-6 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
            <div>
                <p class="section-title">{{ t('Homepage') }}</p>
                <h2 class="mt-1 text-lg font-semibold text-slate-900">{{ t('Hero schedule') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ t('While active, the scheduled hero replaces the entire original hero section.') }}</p>
            </div>
            <Button :label="t('New hero schedule')" icon="pi pi-plus" @click="openHeroCreate" />
        </div>

        <Message v-if="hero_active" severity="success" :closable="false" class="m-4">
            <div class="flex flex-wrap items-center gap-3">
                <img :src="hero_active.image_url" alt="" class="h-14 w-24 rounded-lg object-cover" />
                <div class="min-w-0 flex-1">
                    <p class="font-semibold">{{ t('Hero is active now') }}</p>
                    <p class="truncate text-xs opacity-80">{{ hero_active.subtitle_en || hero_active.subtitle_zh }}</p>
                </div>
                <Tag :value="hero_active.snow_enabled ? t('Snow enabled') : t('Snow disabled')" severity="contrast" rounded />
            </div>
        </Message>

        <div v-if="hero_schedules.length" class="divide-y divide-slate-100">
            <article v-for="schedule in hero_schedules" :key="schedule.id" class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center">
                <img :src="schedule.image_url" alt="" class="h-24 w-full rounded-xl object-cover sm:h-20 sm:w-36" loading="lazy" />
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <Tag :value="scheduleStatus(schedule).label" :severity="scheduleStatus(schedule).severity" rounded />
                        <Tag v-if="schedule.snow_enabled" :value="t('Snow')" severity="info" rounded />
                    </div>
                    <p class="mt-2 line-clamp-2 text-sm font-medium text-slate-800">{{ schedule.subtitle_en || schedule.subtitle_zh }}</p>
                    <p class="mt-2 text-xs text-slate-400">
                        {{ fmtDateTime(schedule.start_at) }} → {{ fmtDateTime(schedule.end_at) }}
                    </p>
                </div>
                <div class="flex shrink-0 justify-end gap-1">
                    <Button icon="pi pi-pencil" text rounded severity="secondary" size="small" :aria-label="t('Edit')" @click="openHeroEdit(schedule)" />
                    <Button icon="pi pi-trash" text rounded severity="danger" size="small" :aria-label="t('Delete')" @click="removeHeroSchedule(schedule)" />
                </div>
            </article>
        </div>
        <div v-else class="px-5 py-12 text-center">
            <i class="pi pi-calendar mb-3 text-3xl text-slate-300" />
            <p class="text-sm text-slate-500">{{ t('No hero schedules yet.') }}</p>
        </div>
    </section>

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

    <Dialog
        v-model:visible="heroDialog.open"
        modal
        :header="heroDialog.id ? t('Edit hero schedule') : t('New hero schedule')"
        :style="{ width: '56rem', maxWidth: '96vw' }"
        :pt="{ content: { class: 'max-h-[76vh] overflow-y-auto' } }"
    >
        <form class="space-y-5" @submit.prevent="saveHeroSchedule">
            <Message v-if="Object.keys(heroForm.errors).length" severity="error" :closable="false">
                {{ Object.values(heroForm.errors)[0] }}
            </Message>
            <div>
                <label class="field-label">{{ t('Hero image') }}</label>
                <button
                    type="button"
                    class="w-full overflow-hidden rounded-xl border-2 border-dashed border-slate-200 bg-slate-50 text-center transition hover:border-brand/40"
                    @click="heroMedia.open = true"
                >
                    <img v-if="heroForm.image_url" :src="heroForm.image_url" alt="" class="aspect-[16/8] w-full object-cover" />
                    <span v-else class="flex min-h-40 flex-col items-center justify-center gap-2 p-6 text-slate-400">
                        <i class="pi pi-image text-3xl" />
                        <span class="text-sm font-semibold">{{ t('Choose or upload hero image') }}</span>
                    </span>
                </button>
                <p v-if="heroForm.errors.image_url" class="field-error">{{ heroForm.errors.image_url }}</p>
            </div>

            <HeroSchedulePreview
                :image-url="heroForm.image_url"
                :subtitle-en="heroForm.subtitle_en"
                :subtitle-zh="heroForm.subtitle_zh"
                :text-color="heroForm.text_color"
                :desktop-font-size="heroForm.desktop_font_size"
                :tablet-font-size="heroForm.tablet_font_size"
                :mobile-font-size="heroForm.mobile_font_size"
                :font-weight="heroForm.font_weight"
                :text-align="heroForm.text_align"
                :vertical-position="heroForm.vertical_position"
                :max-width="heroForm.max_width"
                :line-height="heroForm.line_height"
                :letter-spacing="heroForm.letter_spacing"
                :outline-color="heroForm.outline_color"
                :outline-width="heroForm.outline_width"
                :shadow-enabled="heroForm.shadow_enabled"
                :shadow-intensity="heroForm.shadow_intensity"
                :animation-type="heroForm.animation_type"
                :animation-duration="heroForm.animation_duration"
                :animation-delay="heroForm.animation_delay"
                :animation-easing="heroForm.animation_easing"
                :image-focus="heroForm.image_focus"
                :snow-enabled="heroForm.snow_enabled"
            />

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label">{{ t('English subtitle') }}</label>
                    <Textarea v-model="heroForm.subtitle_en" fluid rows="3" auto-resize maxlength="500" :invalid="!!heroForm.errors.subtitle_en" />
                    <p v-if="heroForm.errors.subtitle_en" class="field-error">{{ heroForm.errors.subtitle_en }}</p>
                </div>
                <div>
                    <label class="field-label">{{ t('Chinese subtitle') }}</label>
                    <Textarea v-model="heroForm.subtitle_zh" fluid rows="3" auto-resize maxlength="500" :invalid="!!heroForm.errors.subtitle_zh" />
                    <p v-if="heroForm.errors.subtitle_zh" class="field-error">{{ heroForm.errors.subtitle_zh }}</p>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-200 p-4">
                <p class="mb-4 text-sm font-semibold text-slate-800">{{ t('Text style') }}</p>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label class="field-label">{{ t('Text color') }}</label>
                        <div class="flex gap-2">
                            <input v-model="heroForm.text_color" type="color" class="h-10 w-12 cursor-pointer rounded-lg border border-slate-200 bg-white p-1" />
                            <InputText v-model="heroForm.text_color" fluid />
                        </div>
                    </div>
                    <div>
                        <label class="field-label">{{ t('Outline color') }}</label>
                        <div class="flex gap-2">
                            <input v-model="heroForm.outline_color" type="color" class="h-10 w-12 cursor-pointer rounded-lg border border-slate-200 bg-white p-1" />
                            <InputText v-model="heroForm.outline_color" fluid />
                        </div>
                    </div>
                    <div>
                        <label class="field-label">{{ t('Desktop size') }}</label>
                        <InputText v-model.number="heroForm.desktop_font_size" type="number" min="18" max="160" fluid />
                    </div>
                    <div>
                        <label class="field-label">{{ t('Tablet size') }}</label>
                        <InputText v-model.number="heroForm.tablet_font_size" type="number" min="16" max="140" fluid />
                    </div>
                    <div>
                        <label class="field-label">{{ t('Mobile size') }}</label>
                        <InputText v-model.number="heroForm.mobile_font_size" type="number" min="14" max="100" fluid />
                    </div>
                    <div>
                        <label class="field-label">{{ t('Font weight') }}</label>
                        <Select v-model="heroForm.font_weight" :options="heroFontWeights" option-label="label" option-value="value" fluid />
                    </div>
                    <div>
                        <label class="field-label">{{ t('Horizontal alignment') }}</label>
                        <Select v-model="heroForm.text_align" :options="heroAlignments" option-label="label" option-value="value" fluid />
                    </div>
                    <div>
                        <label class="field-label">{{ t('Vertical position') }}</label>
                        <Select v-model="heroForm.vertical_position" :options="heroVerticalPositions" option-label="label" option-value="value" fluid />
                    </div>
                    <div>
                        <label class="field-label">{{ t('Image focus') }}</label>
                        <Select v-model="heroForm.image_focus" :options="heroImageFocus" option-label="label" option-value="value" fluid />
                    </div>
                    <div>
                        <label class="field-label">{{ t('Max width') }}: {{ heroForm.max_width }}%</label>
                        <input v-model.number="heroForm.max_width" type="range" min="30" max="100" step="5" class="w-full accent-brand" />
                    </div>
                    <div>
                        <label class="field-label">{{ t('Line height') }}: {{ heroForm.line_height }}%</label>
                        <input v-model.number="heroForm.line_height" type="range" min="80" max="220" step="5" class="w-full accent-brand" />
                    </div>
                    <div>
                        <label class="field-label">{{ t('Letter spacing') }}: {{ heroForm.letter_spacing }}px</label>
                        <input v-model.number="heroForm.letter_spacing" type="range" min="-5" max="20" step="1" class="w-full accent-brand" />
                    </div>
                    <div>
                        <label class="field-label">{{ t('Outline width') }}: {{ heroForm.outline_width }}px</label>
                        <input v-model.number="heroForm.outline_width" type="range" min="0" max="12" step="1" class="w-full accent-brand" />
                    </div>
                </div>

                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-center justify-between gap-4 rounded-xl bg-slate-50 px-4 py-3">
                        <span>
                            <span class="block text-sm font-semibold text-slate-700">{{ t('Text shadow') }}</span>
                            <span class="block text-xs text-slate-400">{{ t('Improves readability without a background overlay.') }}</span>
                        </span>
                        <ToggleSwitch v-model="heroForm.shadow_enabled" />
                    </label>
                    <div>
                        <label class="field-label">{{ t('Shadow intensity') }}: {{ heroForm.shadow_intensity }}%</label>
                        <input v-model.number="heroForm.shadow_intensity" type="range" min="0" max="100" step="5" class="w-full accent-brand" :disabled="!heroForm.shadow_enabled" />
                    </div>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-200 p-4">
                <p class="mb-4 text-sm font-semibold text-slate-800">{{ t('Subtitle animation') }}</p>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="sm:col-span-2">
                        <label class="field-label">{{ t('Animation') }}</label>
                        <Select v-model="heroForm.animation_type" :options="heroAnimations" option-label="label" option-value="value" fluid />
                    </div>
                    <div>
                        <label class="field-label">{{ t('Duration (ms)') }}</label>
                        <InputText v-model.number="heroForm.animation_duration" type="number" min="0" max="3000" fluid />
                    </div>
                    <div>
                        <label class="field-label">{{ t('Delay (ms)') }}</label>
                        <InputText v-model.number="heroForm.animation_delay" type="number" min="0" max="3000" fluid />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="field-label">{{ t('Easing') }}</label>
                        <Select v-model="heroForm.animation_easing" :options="heroEasings" option-label="label" option-value="value" fluid />
                    </div>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label">{{ t('Start') }}</label>
                    <InputText v-model="heroForm.start_at" type="datetime-local" fluid :invalid="!!heroForm.errors.start_at" />
                    <p v-if="heroForm.errors.start_at" class="field-error">{{ heroForm.errors.start_at }}</p>
                </div>
                <div>
                    <label class="field-label">{{ t('End') }}</label>
                    <InputText v-model="heroForm.end_at" type="datetime-local" fluid :invalid="!!heroForm.errors.end_at" />
                    <p v-if="heroForm.errors.end_at" class="field-error">{{ heroForm.errors.end_at }}</p>
                </div>
            </div>

            <label class="flex cursor-pointer items-center justify-between gap-4 rounded-xl bg-slate-50 px-4 py-3">
                <span>
                    <span class="block text-sm font-semibold text-slate-700">{{ t('Snow effect') }}</span>
                    <span class="block text-xs text-slate-400">{{ t('Show falling snow over the hero image.') }}</span>
                </span>
                <ToggleSwitch v-model="heroForm.snow_enabled" />
            </label>

            <p class="rounded-xl bg-amber-50 p-3 text-xs leading-relaxed text-amber-800">
                {{ t('Times use Asia/Jakarta. Schedules cannot overlap.') }}
            </p>

            <div class="flex justify-end gap-2 pt-1">
                <Button type="button" :label="t('Cancel')" severity="secondary" outlined @click="heroDialog.open = false" />
                <Button type="submit" :label="t('Save schedule')" icon="pi pi-check" :loading="heroForm.processing" />
            </div>
        </form>
    </Dialog>

    <MediaDialog
        v-model:visible="heroMedia.open"
        mode="cover"
        base-slug="home-hero"
        :default-alt="t('Homepage hero image')"
        upload-context="hero"
        @pick="pickHeroImage"
    />
</template>
