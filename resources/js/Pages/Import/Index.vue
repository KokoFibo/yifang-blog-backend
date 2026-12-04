<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import { useNotify } from '@/composables/useNotify';
import { get, post, upload } from '@/lib/http';
import { timeAgo } from '@/lib/format';

const props = defineProps({
    storage: { type: Object, required: true },
    latest: { type: Object, default: null },
    zip_ready: { type: Boolean, default: true },
});

const notify = useNotify();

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

const statusOptions = [
    { label: 'Terbit langsung', value: 'published' },
    { label: 'Simpan sebagai draf', value: 'draft' },
];

// ---------------------------------------------------------------- pilih file
function addFiles(list) {
    for (const f of Array.from(list ?? [])) {
        if (!f.name.toLowerCase().endsWith('.zip')) {
            notify.warn(`"${f.name}" bukan file ZIP.`);
            continue;
        }
        if (!files.value.some((x) => x.name === f.name && x.size === f.size)) files.value.push(f);
    }
}
function onDrop(e) {
    dragging.value = false;
    addFiles(e.dataTransfer.files);
}
const sizeLabel = (n) => (n > 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`);

async function scan() {
    if (!files.value.length) return;
    busy.value = true;
    scanWarnings.value = [];
    try {
        const fd = new FormData();
        files.value.forEach((f) => fd.append('files[]', f));
        const res = await upload('/import/upload', fd);
        preview.value = res;
        run.value = res.run;
        opts.upload_images = res.counts.images_found > 0;
        opts.overwrite = false;
        step.value = 'preview';
    } catch (e) {
        scanWarnings.value = e.data?.warnings ?? [];
        notify.err(e, 'Tidak bisa memindai');
    } finally {
        busy.value = false;
    }
}

// ---------------------------------------------------------------- jalankan
const willImport = computed(() => {
    const c = preview.value?.counts;
    return c ? c.en + c.zh - (opts.overwrite ? 0 : c.existing) : 0;
});

async function start() {
    busy.value = true;
    try {
        await post(`/import/${run.value}/start`, { ...opts });
        status.value = { state: 'running', stage: 'scan', counters: {}, log: [] };
        step.value = 'running';
        poll();
    } catch (e) {
        notify.err(e, 'Impor tidak bisa dimulai');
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
            s === 'done' ? notify.ok('Impor selesai.') : notify.warn(status.value.message || 'Impor gagal.', 'Impor gagal');
        }
    };
    tick();
    timer = window.setInterval(tick, 1500);
}

function reset() {
    window.clearInterval(timer);
    files.value = [];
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
    const img = hasImg ? (s.images_done ?? 0) / s.images_total : 1;
    const posts = s.posts_total ? (s.posts_done ?? 0) / s.posts_total : 0;
    return Math.min(100, Math.round((hasImg ? 0.5 * img + 0.5 * posts : posts) * 100));
});
const stageLabel = computed(
    () => ({ scan: 'Membaca file…', start: 'Menyiapkan…', images: 'Mengunggah gambar', posts: 'Menyimpan artikel', done: 'Selesai', error: 'Gagal' })[status.value?.stage] ?? 'Menyiapkan…'
);
const logColor = { info: 'text-slate-300', success: 'text-emerald-400', warn: 'text-amber-300', error: 'text-red-400' };

watch(
    () => status.value?.log?.length,
    () => nextTick(() => logBox.value && (logBox.value.scrollTop = logBox.value.scrollHeight))
);
</script>

<template>
    <Head title="Impor Blog" />

    <PageHeader title="Impor Blog" subtitle="Pindahkan artikel lama (.md) dan gambarnya ke database dan penyimpanan.">
        <Tag value="Khusus Developer" icon="pi pi-lock" severity="contrast" />
        <Button v-if="step !== 'select' && step !== 'running'" label="Impor baru" icon="pi pi-refresh" severity="secondary" outlined @click="reset" />
    </PageHeader>

    <Message v-if="!zip_ready" severity="error" :closable="false" class="mb-5">
        Ekstensi PHP <strong>zip</strong> belum aktif. Aktifkan <code>extension=zip</code> di php.ini lalu restart server.
    </Message>

    <!-- ===================== 1. PILIH FILE ===================== -->
    <section v-if="step === 'select'" class="grid gap-6 lg:grid-cols-[1.4fr_1fr]">
        <div class="card card-pad">
            <h2 class="mb-1 text-base font-bold text-slate-900">1. Unggah file ZIP</h2>
            <p class="mb-5 text-sm text-slate-500">Boleh satu ZIP berisi semuanya, atau beberapa ZIP terpisah (mis. satu untuk artikel, satu untuk gambar).</p>

            <div
                class="flex min-h-[12rem] cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed p-6 text-center transition"
                :class="dragging ? 'border-brand bg-red-50/40' : 'border-slate-200 bg-slate-50 hover:border-brand/40'"
                @click="fileInput.click()"
                @dragover.prevent="dragging = true"
                @dragleave.prevent="dragging = false"
                @drop.prevent="onDrop"
            >
                <i class="pi pi-file-zip mb-3 text-4xl text-slate-300" />
                <p class="text-[14px] font-semibold text-slate-700">Klik atau seret file ZIP ke sini</p>
                <p class="hint">Maks 300 MB per ZIP</p>
            </div>
            <input ref="fileInput" type="file" class="hidden" accept=".zip,application/zip" multiple @change="addFiles($event.target.files); $event.target.value = ''" />

            <ul v-if="files.length" class="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-200">
                <li v-for="(f, i) in files" :key="f.name + f.size" class="flex items-center gap-3 px-4 py-2.5 text-sm">
                    <i class="pi pi-file-zip text-slate-400" />
                    <span class="min-w-0 flex-1 truncate font-medium text-slate-700">{{ f.name }}</span>
                    <span class="text-xs text-slate-400">{{ sizeLabel(f.size) }}</span>
                    <Button icon="pi pi-times" text rounded severity="secondary" size="small" @click="files.splice(i, 1)" />
                </li>
            </ul>

            <Message v-if="scanWarnings.length" severity="warn" :closable="false" class="mt-5">
                <p class="mb-1 font-semibold">Alasan file dilewati:</p>
                <ul class="list-disc pl-5 text-[13px]"><li v-for="w in scanWarnings" :key="w">{{ w }}</li></ul>
            </Message>

            <div v-if="busy" class="mt-5">
                <ProgressBar mode="indeterminate" style="height: 6px" />
                <p class="mt-2 text-xs text-slate-400">Mengunggah dan memindai isi ZIP…</p>
            </div>

            <div class="mt-5 flex justify-end">
                <Button label="Unggah & pindai" icon="pi pi-search" :disabled="!files.length || !zip_ready" :loading="busy" @click="scan" />
            </div>
        </div>

        <aside class="card card-pad self-start text-sm leading-relaxed text-slate-600">
            <h3 class="mb-3 text-base font-bold text-slate-900">Susunan ZIP yang dibaca</h3>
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
                <li>File <code>.md</code> harus berada di folder bernama <code>en</code> atau <code>zh</code>.</li>
                <li>Nama file menjadi slug; <code>en/x.md</code> dan <code>zh/x.md</code> otomatis dipasangkan sebagai terjemahan.</li>
                <li>Gambar dicocokkan lewat <strong>nama file</strong> dari alamat <code>/images/blogs/…</code> di artikel.</li>
            </ul>
            <p class="mt-4 rounded-xl bg-slate-50 p-3 text-xs text-slate-500">
                Di Windows: klik kanan folder → <em>Kirim ke → Folder terkompresi (zip)</em>. Folder artikel ada di
                <code>content-archive/blog</code>, folder gambar di <code>public/images/blogs</code>.
            </p>
        </aside>
    </section>

    <!-- ===================== 2. PRATINJAU ===================== -->
    <section v-else-if="step === 'preview' && preview" class="space-y-6">
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <StatCard label="Artikel Indonesia" :value="preview.counts.en" icon="pi-file" tone="blue" />
            <StatCard label="Artikel Mandarin" :value="preview.counts.zh" icon="pi-language" tone="violet" />
            <StatCard label="Pasangan terjemahan" :value="preview.counts.pairs" icon="pi-link" tone="green" />
            <StatCard label="Sudah ada" :value="preview.counts.existing" icon="pi-exclamation-circle" tone="amber" hint="di database" />
            <StatCard label="Gambar" :value="`${preview.counts.images_found}/${preview.counts.images_referenced}`" icon="pi-images" :tone="preview.counts.images_missing ? 'amber' : 'brand'" hint="ditemukan / dirujuk" />
        </div>

        <Message v-if="preview.counts.images_missing" severity="warn" :closable="false">
            {{ preview.counts.images_missing }} gambar yang dirujuk artikel tidak ada di ZIP. Artikelnya tetap diimpor dan gambarnya tetap memakai alamat lama (/images/blogs/…).
        </Message>
        <Message v-if="preview.warnings.length" severity="warn" :closable="false">
            <p class="mb-1 font-semibold">{{ preview.warnings.length }} file dilewati:</p>
            <ul class="list-disc pl-5 text-[13px]"><li v-for="w in preview.warnings.slice(0, 8)" :key="w">{{ w }}</li></ul>
        </Message>

        <div class="grid items-start gap-6 lg:grid-cols-[1fr_20rem]">
            <div class="card overflow-hidden">
                <div class="border-b border-slate-100 px-5 py-4"><h2 class="font-bold text-slate-900">Artikel yang ditemukan</h2></div>
                <DataTable :value="preview.rows" paginator :rows="10" data-key="slug" row-hover size="small">
                    <Column header="Bahasa" style="width: 7rem">
                        <template #body="{ data }"><Tag :value="data.lang === 'zh' ? 'Mandarin' : 'Indonesia'" severity="secondary" /></template>
                    </Column>
                    <Column field="title" header="Judul" style="min-width: 16rem">
                        <template #body="{ data }">
                            <span class="block truncate text-[13px] font-semibold text-slate-800">{{ data.title }}</span>
                            <span class="block truncate text-xs text-slate-400">/{{ data.lang }}/blogs/{{ data.slug }}</span>
                        </template>
                    </Column>
                    <Column header="Status" style="width: 8rem">
                        <template #body="{ data }"><Tag :value="data.exists ? 'Sudah ada' : 'Baru'" :severity="data.exists ? 'warn' : 'success'" rounded /></template>
                    </Column>
                    <Column header="Sampul" style="width: 6rem">
                        <template #body="{ data }">
                            <i v-if="data.image_found === null" class="pi pi-minus text-slate-300" />
                            <i v-else-if="data.image_found" class="pi pi-check-circle text-emerald-500" />
                            <i v-else class="pi pi-times-circle text-amber-500" v-tooltip.left="'Gambar tidak ada di ZIP'" />
                        </template>
                    </Column>
                </DataTable>
            </div>

            <div class="card card-pad space-y-5">
                <h2 class="font-bold text-slate-900">Pengaturan impor</h2>

                <label class="flex cursor-pointer items-start justify-between gap-4">
                    <span class="text-sm"><span class="block font-semibold text-slate-700">Timpa artikel yang sudah ada</span><span class="text-xs text-slate-400">Bila mati, {{ preview.counts.existing }} artikel yang sudah ada dilewati.</span></span>
                    <ToggleSwitch v-model="opts.overwrite" />
                </label>

                <label class="flex items-start justify-between gap-4" :class="preview.counts.images_found ? 'cursor-pointer' : 'opacity-50'">
                    <span class="text-sm"><span class="block font-semibold text-slate-700">Unggah gambar ke {{ preview.storage.label }}</span><span class="text-xs text-slate-400">WebP + varian responsif; alamat gambar di artikel ditulis ulang.</span></span>
                    <ToggleSwitch v-model="opts.upload_images" :disabled="!preview.counts.images_found" />
                </label>

                <div>
                    <label class="field-label">Status artikel hasil impor</label>
                    <Select v-model="opts.status" :options="statusOptions" option-label="label" option-value="value" fluid />
                </div>

                <Message v-if="!preview.storage.is_s3 && opts.upload_images" severity="info" :closable="false" size="small">
                    Penyimpanan masih lokal (public/uploads). Isi <code>S3_BUCKET</code> di .env untuk memakai AWS S3.
                </Message>

                <Button :label="`Mulai impor (${willImport} artikel)`" icon="pi pi-play" fluid size="large" :disabled="!willImport" :loading="busy" @click="start" />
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
                        <p class="font-bold text-slate-900">{{ step === 'running' ? stageLabel : step === 'done' ? 'Impor selesai' : 'Impor gagal' }}</p>
                        <p v-if="status.startedAt" class="text-xs text-slate-400">dimulai {{ timeAgo(status.startedAt) }}</p>
                    </div>
                </div>
                <span class="text-2xl font-extrabold text-slate-900">{{ percent }}%</span>
            </div>
            <ProgressBar :value="percent" :show-value="false" style="height: 8px" />

            <dl class="mt-5 grid grid-cols-2 gap-4 text-sm sm:grid-cols-5">
                <div><dt class="text-xs text-slate-400">Gambar</dt><dd class="font-bold text-slate-800">{{ c.images_done ?? 0 }}/{{ c.images_total ?? 0 }}<span v-if="c.images_failed" class="ml-1 text-xs font-semibold text-amber-600">({{ c.images_failed }} gagal)</span></dd></div>
                <div><dt class="text-xs text-slate-400">Artikel</dt><dd class="font-bold text-slate-800">{{ c.posts_done ?? 0 }}/{{ c.posts_total ?? 0 }}</dd></div>
                <div><dt class="text-xs text-slate-400">Baru</dt><dd class="font-bold text-emerald-600">{{ c.created ?? 0 }}</dd></div>
                <div><dt class="text-xs text-slate-400">Diperbarui</dt><dd class="font-bold text-sky-600">{{ c.updated ?? 0 }}</dd></div>
                <div><dt class="text-xs text-slate-400">Dilewati</dt><dd class="font-bold text-slate-500">{{ c.skipped ?? 0 }}</dd></div>
            </dl>

            <Message v-if="step === 'error'" severity="error" :closable="false" class="mt-5">{{ status.message || 'Terjadi kesalahan.' }} Tidak ada artikel yang disimpan sebagian: database dikembalikan seperti semula.</Message>

            <div v-if="step === 'done'" class="mt-5 flex flex-wrap items-center gap-3 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800">
                <i class="pi pi-info-circle" />
                <span class="flex-1">Langkah berikutnya: periksa artikel, lalu klik <strong>Terbitkan situs</strong> di bilah atas agar frontend dibangun ulang.</span>
                <Link href="/posts"><Button label="Lihat artikel" icon="pi pi-arrow-right" icon-pos="right" size="small" /></Link>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="border-b border-slate-100 px-5 py-3"><h2 class="text-sm font-bold text-slate-900">Log</h2></div>
            <div ref="logBox" class="thin-scroll max-h-80 overflow-y-auto bg-slate-900 p-4 font-mono text-[12px] leading-relaxed">
                <p v-for="(l, i) in status.log ?? []" :key="i" :class="logColor[l.level] ?? 'text-slate-300'"><span class="mr-2 text-slate-500">{{ l.t }}</span>{{ l.text }}</p>
                <p v-if="!(status.log ?? []).length" class="text-slate-500">Menunggu…</p>
            </div>
        </div>
    </section>
</template>
