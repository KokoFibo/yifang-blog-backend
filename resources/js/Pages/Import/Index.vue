<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import { useNotify } from '@/composables/useNotify';
import { get, post, upload } from '@/lib/http';
import { timeAgo } from '@/lib/format';
import { useI18n } from '@/lib/i18n';

const props = defineProps({
    storage: { type: Object, required: true },
    latest: { type: Object, default: null },
    zip_ready: { type: Boolean, default: true },
});

const notify = useNotify();
const { t } = useI18n();

// select -> preview -> running -> done | error
const step = ref('select');
const files = ref([]);
const busy = ref(false);
const scanWarnings = ref([]);
const dragging = ref(false);
const fileInput = ref();
const preview = ref(null);
const run = ref(null);
const status = ref(null);
const logBox = ref();
const opts = reactive({ overwrite: false, upload_images: true, status: 'published' });
let timer = null;

const statusOptions = computed(() => [
    { label: t('Publish immediately'), value: 'published' },
    { label: t('Save as draft'), value: 'draft' },
]);

// ---------------------------------------------------------------- pilih file
// Isi folder dikirim per batch kecil: PHP membatasi jumlah file per request (max_file_uploads, default 20)
// dan ukuran body (post_max_size).
const folderFiles = ref([]); // [{ file: File, path: 'blog/en/judul.md' }]
const folderInput = ref();
const progress = reactive({ done: 0, total: 0, label: '' });
const RELEVANT = /\.(md|jpe?g|png|webp|gif|avif)$/i;
const MAX_MD = 5 * 1048576;
const MAX_IMG = 12 * 1048576;
const BATCH_FILES = 10;
const BATCH_BYTES = 5 * 1048576;

function addFiles(list) {
    for (const f of Array.from(list ?? [])) {
        if (!f.name.toLowerCase().endsWith('.zip')) {
            notify.warn(t('{name} is not a ZIP file. Use “Choose folder” for folders.', { name: f.name }));
            continue;
        }
        if (!files.value.some((x) => x.name === f.name && x.size === f.size)) files.value.push(f);
    }
}

/** Tambahkan satu file dari folder, abaikan yang tidak relevan (hanya .md dan gambar). */
function addFolderFile(file, path, skipped) {
    const p = String(path).replace(/\\/g, '/').replace(/^\/+/, '');
    const name = p.split('/').pop();
    if (!RELEVANT.test(name) || p.split('/').some((seg) => seg.startsWith('.') || seg === '__MACOSX')) return;
    if (file.size > (/\.md$/i.test(name) ? MAX_MD : MAX_IMG)) {
        skipped.push(`${name} (terlalu besar)`);
        return;
    }
    if (!folderFiles.value.some((x) => x.path === p && x.file.size === file.size)) folderFiles.value.push({ file, path: p });
}

function onPickFolder(e) {
    const skipped = [];
    for (const f of Array.from(e.target.files ?? [])) addFolderFile(f, f.webkitRelativePath || f.name, skipped);
    e.target.value = '';
    afterFolderAdd(skipped);
}

function afterFolderAdd(skipped) {
    if (skipped.length) notify.warn(t('{count} file(s) skipped: {files}', { count: skipped.length, files: `${skipped.slice(0, 3).join(', ')}${skipped.length > 3 ? '…' : ''}` }));
    if (!folderFiles.value.length && !skipped.length) notify.warn(t('The folder contains no .md or image files.'));
}

const readEntries = (reader) => new Promise((ok, fail) => reader.readEntries(ok, fail));
const entryFile = (entry) => new Promise((ok, fail) => entry.file(ok, fail));

/** Telusuri folder hasil seret-lepas (readEntries hanya mengembalikan ±100 entri per panggilan). */
async function walk(entry, prefix, skipped) {
    if (entry.isFile) {
        const file = await entryFile(entry);
        if (!prefix && file.name.toLowerCase().endsWith('.zip')) addFiles([file]);
        else addFolderFile(file, prefix + entry.name, skipped);
        return;
    }
    const reader = entry.createReader();
    for (;;) {
        const batch = await readEntries(reader);
        if (!batch.length) break;
        for (const child of batch) await walk(child, `${prefix}${entry.name}/`, skipped);
    }
}

async function onDrop(e) {
    dragging.value = false;
    // webkitGetAsEntry harus dipanggil sebelum await pertama, karena item hilang setelah event selesai
    const entries = Array.from(e.dataTransfer.items ?? []).map((i) => i.webkitGetAsEntry?.()).filter(Boolean);
    if (!entries.length) return addFiles(e.dataTransfer.files);
    const skipped = [];
    try {
        for (const entry of entries) await walk(entry, '', skipped);
    } catch {
        notify.warn(t('Some folder contents could not be read.'));
    }
    afterFolderAdd(skipped);
}

const sizeLabel = (n) => (n > 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`);
const folderStats = computed(() => {
    const md = folderFiles.value.filter((x) => /\.md$/i.test(x.path)).length;
    return { md, img: folderFiles.value.length - md, bytes: folderFiles.value.reduce((n, x) => n + x.file.size, 0) };
});

/** Bagi file folder jadi batch: maks 10 file dan ±5 MB per request (satu file besar dikirim sendirian). */
function makeBatches(list) {
    const out = [];
    let cur = [];
    let bytes = 0;
    for (const item of list) {
        if (cur.length && (cur.length >= BATCH_FILES || bytes + item.file.size > BATCH_BYTES)) {
            out.push(cur);
            cur = [];
            bytes = 0;
        }
        cur.push(item);
        bytes += item.file.size;
    }
    if (cur.length) out.push(cur);
    return out;
}

async function sendBatch(id, batch) {
    const fd = new FormData();
    batch.forEach((it) => {
        fd.append('files[]', it.file, it.file.name);
        fd.append('paths[]', it.path);
    });
    try {
        await upload(`/import/${id}/files`, fd);
    } catch (e) {
        if (e.status && e.status < 500 && e.status !== 0) throw e; // kesalahan validasi: tidak perlu diulang
        await upload(`/import/${id}/files`, fd); // koneksi sesaat putus: coba sekali lagi
    }
}

async function scan() {
    if (!files.value.length && !folderFiles.value.length) return;
    busy.value = true;
    scanWarnings.value = [];
    progress.done = 0;
    progress.total = files.value.length + folderFiles.value.length;
    try {
        const { run: id } = await post('/import/begin');

        for (const zip of files.value) {
            progress.label = t('Uploading {name}…', { name: zip.name });
            const fd = new FormData();
            fd.append('files[]', zip);
            await upload(`/import/${id}/zip`, fd);
            progress.done += 1;
        }
        for (const batch of makeBatches(folderFiles.value)) {
            progress.label = t('Uploading folder ({done}/{total})…', { done: progress.done, total: progress.total });
            await sendBatch(id, batch);
            progress.done += batch.length;
        }

        progress.label = t('Scanning files…');
        const res = await post(`/import/${id}/scan`);
        preview.value = res;
        run.value = res.run;
        opts.upload_images = res.counts.images_found > 0;
        opts.overwrite = false;
        step.value = 'preview';
    } catch (e) {
        scanWarnings.value = e.data?.warnings ?? [];
        notify.err(e, t('Unable to scan'));
    } finally {
        busy.value = false;
    }
}

// ---------------------------------------------------------------- jalankan
const articleWillImport = computed(() => {
    const c = preview.value?.counts;
    return c ? c.en + c.zh - (opts.overwrite ? 0 : c.existing) : 0;
});
const willProcess = computed(() => {
    const c = preview.value?.counts;
    if (!c) return 0;
    return c.mode === 'images' ? c.images_found : articleWillImport.value;
});
const importLabel = computed(() =>
    preview.value?.counts.mode === 'images' ? t('Import {count} images', { count: willProcess.value }) : t('Start import ({count} articles)', { count: willProcess.value })
);
const isMediaOnly = computed(
    () =>
        preview.value?.counts.mode === 'images' ||
        (!preview.value && status.value?.counters?.posts_total === 0 && (status.value?.counters?.images_total ?? 0) > 0)
);

async function start() {
    busy.value = true;
    try {
        await post(`/import/${run.value}/start`, { ...opts });
        status.value = { state: 'running', stage: 'scan', counters: {}, log: [] };
        step.value = 'running';
        poll();
    } catch (e) {
        notify.err(e, t('Import could not start'));
    } finally {
        busy.value = false;
    }
}

function poll() {
    window.clearInterval(timer);
    const tick = async () => {
        try {
            status.value = await get(`/import/${run.value}/status`);
        } catch {
            return; // koneksi sesaat putus: coba lagi di putaran berikutnya
        }
        const s = status.value.state;
        if (s === 'done' || s === 'error') {
            window.clearInterval(timer);
            step.value = s;
            s === 'done' ? notify.ok(t('Import complete.')) : notify.warn(status.value.message || t('Import failed.'), t('Import failed'));
        }
    };
    tick();
    timer = window.setInterval(tick, 1500);
}

function reset() {
    window.clearInterval(timer);
    files.value = [];
    folderFiles.value = [];
    preview.value = null;
    run.value = null;
    status.value = null;
    step.value = 'select';
}

onMounted(() => {
    // lanjutkan tampilan impor terakhir setelah halaman dimuat ulang
    if (props.latest?.run) {
        run.value = props.latest.run;
        status.value = props.latest;
        const s = props.latest.state;
        step.value = s === 'running' ? 'running' : s === 'done' ? 'done' : 'error';
        if (s === 'running') poll();
    }
});
onBeforeUnmount(() => window.clearInterval(timer));

// ---------------------------------------------------------------- progres
const c = computed(() => status.value?.counters ?? {});
const percent = computed(() => {
    if (status.value?.state === 'done') return 100;
    const s = c.value;
    const hasImg = (s.images_total ?? 0) > 0;
    const hasPosts = (s.posts_total ?? 0) > 0;
    const img = hasImg ? (s.images_done ?? 0) / s.images_total : 1;
    const posts = hasPosts ? (s.posts_done ?? 0) / s.posts_total : 0;
    const value = hasImg && hasPosts ? 0.5 * img + 0.5 * posts : hasImg ? img : posts;
    return Math.min(100, Math.round(value * 100));
});
const mediaSuccess = computed(() => Math.max(0, (c.value.images_total ?? 0) - (c.value.images_failed ?? 0)));
const stageLabel = computed(
    () => t({ scan: 'Reading files…', start: 'Preparing…', images: 'Uploading images', posts: 'Saving articles', done: 'Complete', error: 'Failed' }[status.value?.stage] ?? 'Preparing…')
);
const logColor = { info: 'text-slate-300', success: 'text-emerald-400', warn: 'text-amber-300', error: 'text-red-400' };

watch(
    () => status.value?.log?.length,
    () => nextTick(() => logBox.value && (logBox.value.scrollTop = logBox.value.scrollHeight))
);
</script>

<template>
    <Head :title="t('Import Blog')" />

    <PageHeader :title="t('Import Blog')" :subtitle="t('Import articles (.md), images, or both into the database and storage.')">
        <Link href="/developer"><Button :label="t('Developer Dashboard')" icon="pi pi-arrow-left" severity="secondary" outlined /></Link>
        <Tag :value="t('Developer only')" icon="pi pi-lock" severity="contrast" />
        <Button v-if="step !== 'select' && step !== 'running'" :label="t('New import')" icon="pi pi-refresh" severity="secondary" outlined @click="reset" />
    </PageHeader>

    <Message v-if="!zip_ready" severity="error" :closable="false" class="mb-5">
        {{ t('The PHP zip extension is not enabled. Enable extension=zip and restart the server.') }}
    </Message>

    <!-- ===================== 1. PILIH FILE ===================== -->
    <section v-if="step === 'select'" class="grid gap-6 lg:grid-cols-[1.4fr_1fr]">
        <div class="card card-pad">
            <h2 class="mb-1 text-base font-bold text-slate-900">{{ t('1. Upload ZIP or folder') }}</h2>
            <p class="mb-5 text-sm text-slate-500">
                {{ t('Include at least .md articles or images. Both can be combined in one import.') }}
            </p>

            <div
                class="flex min-h-[12rem] cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed p-6 text-center transition"
                :class="dragging ? 'border-brand bg-red-50/40' : 'border-slate-200 bg-slate-50 hover:border-brand/40'"
                @click="fileInput.click()"
                @dragover.prevent="dragging = true"
                @dragleave.prevent="dragging = false"
                @drop.prevent="onDrop"
            >
                <i class="pi pi-file-zip mb-3 text-4xl text-slate-300" />
                <p class="text-[14px] font-semibold text-slate-700">{{ t('Drag a ZIP file or folder here') }}</p>
                <p class="hint">{{ t('Max 300 MB per ZIP · max 12 MB per file') }}</p>
                <div class="mt-4 flex flex-wrap justify-center gap-2" @click.stop>
                    <Button :label="t('Choose ZIP')" icon="pi pi-file-zip" severity="secondary" outlined size="small" @click="fileInput.click()" />
                    <Button :label="t('Choose folder')" icon="pi pi-folder-open" severity="secondary" outlined size="small" @click="folderInput.click()" />
                </div>
            </div>
            <input ref="fileInput" type="file" class="hidden" accept=".zip,application/zip" multiple @change="addFiles($event.target.files); $event.target.value = ''" />
            <input ref="folderInput" type="file" class="hidden" webkitdirectory directory multiple @change="onPickFolder" />

            <ul v-if="files.length || folderFiles.length" class="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-200">
                <li v-if="folderFiles.length" class="flex items-center gap-3 px-4 py-2.5 text-sm">
                    <i class="pi pi-folder text-slate-400" />
                    <span class="min-w-0 flex-1 truncate font-medium text-slate-700">{{ t('Folder: {md} articles (.md), {img} images', { md: folderStats.md, img: folderStats.img }) }}</span>
                    <span class="text-xs text-slate-400">{{ sizeLabel(folderStats.bytes) }}</span>
                    <Button icon="pi pi-times" text rounded severity="secondary" size="small" :disabled="busy" @click="folderFiles = []" />
                </li>
                <li v-for="(f, i) in files" :key="f.name + f.size" class="flex items-center gap-3 px-4 py-2.5 text-sm">
                    <i class="pi pi-file-zip text-slate-400" />
                    <span class="min-w-0 flex-1 truncate font-medium text-slate-700">{{ f.name }}</span>
                    <span class="text-xs text-slate-400">{{ sizeLabel(f.size) }}</span>
                    <Button icon="pi pi-times" text rounded severity="secondary" size="small" @click="files.splice(i, 1)" />
                </li>
            </ul>

            <Message v-if="scanWarnings.length" severity="warn" :closable="false" class="mt-5">
                <p class="mb-1 font-semibold">{{ t('Files skipped:') }}</p>
                <ul class="list-disc pl-5 text-[13px]"><li v-for="w in scanWarnings" :key="w">{{ w }}</li></ul>
            </Message>

            <div v-if="busy" class="mt-5">
                <ProgressBar v-if="progress.total" :value="Math.round((progress.done / progress.total) * 100)" :show-value="false" style="height: 6px" />
                <ProgressBar v-else mode="indeterminate" style="height: 6px" />
                <p class="mt-2 text-xs text-slate-400">{{ progress.label || t('Uploading…') }}</p>
            </div>

            <div class="mt-5 flex justify-end">
                <Button :label="t('Upload & scan')" icon="pi pi-search" :disabled="(!files.length && !folderFiles.length) || (files.length > 0 && !zip_ready)" :loading="busy" @click="scan" />
            </div>
        </div>

        <aside class="card card-pad self-start text-sm leading-relaxed text-slate-600">
            <h3 class="mb-3 text-base font-bold text-slate-900">{{ t('Supported ZIP / folder structure') }}</h3>
            <pre class="overflow-x-auto rounded-xl bg-slate-900 p-4 text-[12px] leading-relaxed text-slate-200">blog/
├─ en/
│   ├─ judul-artikel.md
│   └─ …
├─ zh/
│   ├─ judul-artikel.md
│   └─ …
images/blogs/
    ├─ gambar-1.webp
    └─ …</pre>
            <ul class="mt-4 list-disc space-y-1.5 pl-5">
                <li>{{ t('Articles only: .md files must be inside en or zh folders.') }}</li>
                <li>{{ t('Images only: every valid image is uploaded to Media and no articles are created.') }}</li>
                <li>{{ t('Articles + images: only images referenced as /images/blogs/… are uploaded.') }}</li>
                <li>{{ t('The filename becomes the slug; en/x.md and zh/x.md are paired automatically.') }}</li>
                <li>{{ t('Images are matched by filename from /images/blogs/… references.') }}</li>
                <li>{{ t('Use unique image filenames because matching is filename-based.') }}</li>
                <li>{{ t('Supported images: JPG, PNG, WebP, GIF, and AVIF.') }}</li>
            </ul>
            <p class="mt-4 rounded-xl bg-slate-50 p-3 text-xs text-slate-500">
                {{ t('No ZIP required: choose the article folder and image folder directly. Only .md and image files are sent.') }}
            </p>
        </aside>
    </section>

    <!-- ===================== 2. PRATINJAU ===================== -->
    <section v-else-if="step === 'preview' && preview" class="space-y-6">
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <StatCard :label="t('English articles')" :value="preview.counts.en" icon="pi-file" tone="blue" />
            <StatCard :label="t('Chinese articles')" :value="preview.counts.zh" icon="pi-language" tone="violet" />
            <StatCard :label="t('Translation pairs')" :value="preview.counts.pairs" icon="pi-link" tone="green" />
            <StatCard :label="t('Already exists')" :value="preview.counts.existing" icon="pi-exclamation-circle" tone="amber" :hint="t('in database')" />
            <StatCard :label="t('Images')" :value="`${preview.counts.images_found}/${preview.counts.images_referenced}`" icon="pi-images" :tone="preview.counts.images_missing ? 'amber' : 'brand'" :hint="preview.counts.mode === 'images' ? t('images to import') : t('found / referenced')" />
        </div>

        <Message v-if="preview.counts.mode === 'images'" severity="info" :closable="false">
            {{ t('Images-only mode: {count} images will be uploaded to {storage} and added to Media. No articles will be created.', { count: preview.counts.images_found, storage: preview.storage.label }) }}
        </Message>
        <Message v-if="preview.counts.images_missing" severity="warn" :closable="false">
            {{ t('{count} image(s) referenced by articles were not found. The articles will still be imported and keep their old image URLs.', { count: preview.counts.images_missing }) }}
        </Message>
        <Message v-if="preview.warnings.length" severity="warn" :closable="false">
            <p class="mb-1 font-semibold">{{ t('{count} file(s) skipped:', { count: preview.warnings.length }) }}</p>
            <ul class="list-disc pl-5 text-[13px]"><li v-for="w in preview.warnings.slice(0, 8)" :key="w">{{ w }}</li></ul>
        </Message>

        <div class="grid items-start gap-6 lg:grid-cols-[1fr_20rem]">
            <div class="card overflow-hidden">
                <div class="border-b border-slate-100 px-5 py-4"><h2 class="font-bold text-slate-900">{{ preview.counts.mode === 'images' ? t('Image import mode') : t('Articles found') }}</h2></div>
                <DataTable :value="preview.rows" paginator :rows="10" data-key="slug" row-hover scrollable table-style="min-width: 42rem" size="small" :empty-message="t('No articles; images will be imported as media.')">
                    <Column :header="t('Language')" style="width: 7rem">
                        <template #body="{ data }"><Tag :value="data.lang === 'zh' ? t('Chinese') : t('English')" severity="secondary" /></template>
                    </Column>
                    <Column field="title" :header="t('Title')" style="min-width: 16rem">
                        <template #body="{ data }">
                            <span class="block truncate text-[13px] font-semibold text-slate-800">{{ data.title }}</span>
                            <span class="block truncate text-xs text-slate-400">/{{ data.lang }}/blogs/{{ data.slug }}</span>
                        </template>
                    </Column>
                    <Column :header="t('Status')" style="width: 8rem">
                        <template #body="{ data }"><Tag :value="data.exists ? t('Already exists') : t('New')" :severity="data.exists ? 'warn' : 'success'" rounded /></template>
                    </Column>
                    <Column :header="t('Cover')" style="width: 6rem">
                        <template #body="{ data }">
                            <i v-if="data.image_found === null" class="pi pi-minus text-slate-300" />
                            <i v-else-if="data.image_found" class="pi pi-check-circle text-emerald-500" />
                            <i v-else class="pi pi-times-circle text-amber-500" v-tooltip.left="t('Image is missing from the import source')" />
                        </template>
                    </Column>
                </DataTable>
            </div>

            <div class="card card-pad space-y-5">
                <h2 class="font-bold text-slate-900">{{ t('Import settings') }}</h2>

                <label v-if="preview.counts.mode === 'articles'" class="flex cursor-pointer items-start justify-between gap-4">
                    <span class="text-sm"><span class="block font-semibold text-slate-700">{{ t('Overwrite existing articles') }}</span><span class="text-xs text-slate-400">{{ t('When disabled, {count} existing articles are skipped.', { count: preview.counts.existing }) }}</span></span>
                    <ToggleSwitch v-model="opts.overwrite" />
                </label>

                <label class="flex items-start justify-between gap-4" :class="preview.counts.images_found ? 'cursor-pointer' : 'opacity-50'">
                    <span class="text-sm">
                        <span class="block font-semibold text-slate-700">{{ preview.counts.mode === 'images' ? t('Media library') : t('Upload images to {storage}', { storage: preview.storage.label }) }}</span>
                        <span class="text-xs text-slate-400">{{ preview.counts.mode === 'images' ? t('Images are stored as WebP with responsive variants.') : t('WebP + responsive variants; image URLs in articles are rewritten.') }}</span>
                    </span>
                    <ToggleSwitch v-model="opts.upload_images" :disabled="preview.counts.mode === 'images' || !preview.counts.images_found" />
                </label>

                <div v-if="preview.counts.mode === 'articles'">
                    <label class="field-label">{{ t('Imported article status') }}</label>
                    <Select v-model="opts.status" :options="statusOptions" option-label="label" option-value="value" fluid />
                </div>

                <Message v-if="!preview.storage.is_s3 && opts.upload_images" severity="info" :closable="false" size="small">
                    {{ t('Storage is local (public/uploads). Set S3_BUCKET in .env to use AWS S3.') }}
                </Message>

                <Button :label="importLabel" icon="pi pi-play" fluid size="large" :disabled="!willProcess" :loading="busy" @click="start" />
            </div>
        </div>
    </section>

    <!-- ===================== 3. PROGRES / HASIL ===================== -->
    <section v-else-if="status && (step === 'running' || step === 'done' || step === 'error')" class="space-y-6">
        <div class="card card-pad">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <i v-if="step === 'running'" class="pi pi-spin pi-spinner text-xl text-brand" />
                    <i v-else-if="step === 'done'" class="pi pi-check-circle text-xl text-emerald-500" />
                    <i v-else class="pi pi-times-circle text-xl text-red-500" />
                    <div>
                        <p class="font-bold text-slate-900">{{ step === 'running' ? stageLabel : step === 'done' ? t('Import complete') : t('Import failed') }}</p>
                        <p v-if="status.startedAt" class="text-xs text-slate-400">{{ t('started {time}', { time: timeAgo(status.startedAt) }) }}</p>
                    </div>
                </div>
                <span class="text-2xl font-normal text-slate-900">{{ percent }}%</span>
            </div>
            <ProgressBar :value="percent" :show-value="false" style="height: 8px" />

            <dl class="mt-5 grid grid-cols-2 gap-4 text-sm sm:grid-cols-5">
                <div><dt class="text-xs text-slate-400">{{ t('Images') }}</dt><dd class="font-bold text-slate-800">{{ c.images_done ?? 0 }}/{{ c.images_total ?? 0 }}<span v-if="c.images_failed" class="ml-1 text-xs font-semibold text-amber-600">({{ c.images_failed }} {{ t('failed') }})</span></dd></div>
                <div><dt class="text-xs text-slate-400">{{ t('Articles') }}</dt><dd class="font-bold text-slate-800">{{ c.posts_done ?? 0 }}/{{ c.posts_total ?? 0 }}</dd></div>
                <div><dt class="text-xs text-slate-400">{{ t('New') }}</dt><dd class="font-bold text-emerald-600">{{ c.created ?? 0 }}</dd></div>
                <div><dt class="text-xs text-slate-400">{{ t('Updated') }}</dt><dd class="font-bold text-sky-600">{{ c.updated ?? 0 }}</dd></div>
                <div><dt class="text-xs text-slate-400">{{ t('Skipped') }}</dt><dd class="font-bold text-slate-500">{{ c.skipped ?? 0 }}</dd></div>
            </dl>

            <Message v-if="step === 'error'" severity="error" :closable="false" class="mt-5">{{ status.message || t('Something went wrong.') }} {{ t('Check the import log for files that failed.') }}</Message>

            <div v-if="step === 'done'" class="mt-5 flex flex-wrap items-center gap-3 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800">
                <i class="pi pi-info-circle" />
                <span v-if="isMediaOnly" class="flex-1">
                    {{ mediaSuccess ? t('{count} images were added to Media and can be used while editing articles.', { count: mediaSuccess }) : t('No images were imported. Check the log for details.') }}
                </span>
                <span v-else class="flex-1">{{ t('Next, review the articles and publish the site to rebuild the frontend.') }}</span>
                <Link :href="isMediaOnly ? '/media' : '/posts'">
                    <Button :label="isMediaOnly ? t('View media') : t('View articles')" icon="pi pi-arrow-right" icon-pos="right" size="small" />
                </Link>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="border-b border-slate-100 px-5 py-3"><h2 class="text-sm font-bold text-slate-900">Log</h2></div>
            <div ref="logBox" class="thin-scroll max-h-80 overflow-y-auto bg-slate-900 p-4 font-mono text-[12px] leading-relaxed">
                <p v-for="(l, i) in status.log ?? []" :key="i" :class="logColor[l.level] ?? 'text-slate-300'"><span class="mr-2 text-slate-500">{{ l.t }}</span>{{ l.text }}</p>
                <p v-if="!(status.log ?? []).length" class="text-slate-500">{{ t('Waiting…') }}</p>
            </div>
        </div>
    </section>
</template>
