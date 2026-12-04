<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import PageHeader from '@/Components/PageHeader.vue';
import { bytes, fmtDateTime, previewUrl } from '@/lib/format';
import { upload, qs } from '@/lib/http';
import { useNotify } from '@/composables/useNotify';

const props = defineProps({
    media: { type: Object, required: true },
    filters: { type: Object, required: true },
    can_manage: { type: Boolean, default: false },
    can_upload: { type: Boolean, default: false },
});

const page = usePage();
const confirm = useConfirm();
const notify = useNotify();
const frontendUrl = computed(() => page.props.app.frontendUrl);

const f = reactive({ q: props.filters.q, kind: props.filters.kind });
const kinds = [
    { label: 'Semua jenis', value: '' },
    { label: 'Sampul', value: 'cover' },
    { label: 'Isi artikel', value: 'inline' },
    { label: 'OG (media sosial)', value: 'og' },
];
const kindLabel = { cover: 'Sampul', inline: 'Isi artikel', og: 'OG' };

function go(extra = {}) {
    router.get('/media', { q: f.q, kind: f.kind, ...extra }, { preserveState: true, preserveScroll: true, replace: true, only: ['media', 'filters'] });
}
let timer;
watch(() => f.q, () => { window.clearTimeout(timer); timer = window.setTimeout(() => go({ page: 1 }), 350); });
watch(() => f.kind, () => go({ page: 1 }));

// ---- Detail & alt text ----
const detail = reactive({ open: false, item: null });
const altForm = useForm({ alt: '' });
function openDetail(m) {
    detail.item = m;
    altForm.defaults({ alt: m.alt ?? '' });
    altForm.reset();
    detail.open = true;
}
function saveAlt() {
    altForm.put(`/media/${detail.item.id}`, { preserveScroll: true, onSuccess: () => (detail.open = false) });
}
function copyUrl(url) {
    navigator.clipboard?.writeText(url).then(() => notify.ok('Tautan gambar disalin.'));
}
function remove(m) {
    const inUse = m.usage > 0;
    confirm.require({
        header: inUse ? 'Gambar masih dipakai' : 'Hapus gambar?',
        message: inUse
            ? `Gambar ini dipakai di ${m.usage} artikel. Jika dihapus, gambarnya akan hilang dari artikel tersebut. Tetap hapus?`
            : 'File gambar dan semua variannya akan dihapus permanen dari penyimpanan.',
        icon: inUse ? 'pi pi-exclamation-triangle' : 'pi pi-trash',
        rejectProps: { label: 'Batal', severity: 'secondary', outlined: true },
        acceptProps: { label: inUse ? 'Hapus paksa' : 'Hapus', severity: 'danger' },
        accept: () => {
            detail.open = false;
            router.delete(`/media/${m.id}${qs({ force: inUse ? 1 : '' })}`, { preserveScroll: true });
        },
    });
}

// ---- Unggah ----
const up = reactive({ open: false, file: null, preview: '', base: '', alt: '', kind: 'inline', busy: false });
const fileInput = ref();
function openUpload() {
    Object.assign(up, { open: true, file: null, preview: '', base: '', alt: '', kind: 'inline', busy: false });
}
function setFile(file) {
    if (!file) return;
    if (!file.type.startsWith('image/')) return notify.warn('File harus berupa gambar');
    up.file = file;
    if (up.preview) URL.revokeObjectURL(up.preview);
    up.preview = URL.createObjectURL(file);
    if (!up.base) up.base = file.name.replace(/\.[^.]+$/, '');
}
async function doUpload() {
    if (!up.file) return;
    if (!up.base.trim()) return notify.warn('Isi nama dasar file (mis. judul artikel).');
    if (up.kind !== 'og' && !up.alt.trim()) return notify.warn('Isi teks alternatif (alt) untuk SEO.');
    up.busy = true;
    try {
        const fd = new FormData();
        fd.append('file', up.file);
        fd.append('kind', up.kind);
        fd.append('slug', up.base);
        fd.append('alt', up.alt);
        const m = await upload('/ajax/media', fd);
        notify.ok(`${bytes(m.bytes_in)} → ${bytes(m.bytes_out)} WebP`, 'Gambar diunggah');
        up.open = false;
        router.reload({ only: ['media'] });
    } catch (e) {
        notify.err(e);
    } finally {
        up.busy = false;
    }
}
</script>

<template>
    <Head title="Media" />

    <PageHeader title="Media" :subtitle="`${media.total} gambar`">
        <Button v-if="can_upload" label="Unggah gambar" icon="pi pi-upload" @click="openUpload" />
    </PageHeader>

    <div class="card card-pad mb-5 flex flex-wrap items-center gap-3">
        <IconField class="w-full sm:w-72"><InputIcon class="pi pi-search" /><InputText v-model="f.q" placeholder="Cari nama file atau alt…" fluid /></IconField>
        <Select v-model="f.kind" :options="kinds" option-label="label" option-value="value" class="w-full sm:w-48" />
    </div>

    <div v-if="media.data.length" class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
        <button v-for="m in media.data" :key="m.id" class="card group overflow-hidden text-left transition hover:-translate-y-0.5 hover:shadow-lg" @click="openDetail(m)">
            <div class="relative aspect-[4/3] bg-slate-100">
                <img :src="previewUrl(m.url, frontendUrl)" :alt="m.alt ?? ''" loading="lazy" class="h-full w-full object-cover" />
                <span class="absolute left-2 top-2 rounded-md bg-black/60 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">{{ kindLabel[m.kind] }}</span>
                <span v-if="m.usage" class="absolute right-2 top-2 rounded-md bg-emerald-500 px-1.5 py-0.5 text-[10px] font-bold text-white">{{ m.usage }} artikel</span>
            </div>
            <div class="p-3">
                <p class="truncate text-xs font-semibold text-slate-700">{{ m.alt || '(tanpa alt)' }}</p>
                <p class="mt-0.5 text-[11px] text-slate-400">{{ m.width }}×{{ m.height }} · {{ bytes(m.bytes_stored) }}</p>
            </div>
        </button>
    </div>
    <div v-else class="card py-16 text-center">
        <i class="pi pi-images mb-3 text-4xl text-slate-300" />
        <p class="text-slate-500">Belum ada gambar.</p>
    </div>

    <Paginator
        v-if="media.total > media.per_page"
        class="mt-5"
        :rows="media.per_page"
        :first="(media.page - 1) * media.per_page"
        :total-records="media.total"
        @page="(e) => go({ page: e.page + 1 })"
    />

    <!-- Detail -->
    <Dialog v-model:visible="detail.open" modal header="Detail gambar" :style="{ width: '44rem', maxWidth: '96vw' }">
        <div v-if="detail.item" class="grid gap-6 md:grid-cols-[1.2fr_1fr]">
            <div class="overflow-hidden rounded-xl bg-slate-100">
                <img :src="previewUrl(detail.item.url, frontendUrl)" :alt="detail.item.alt ?? ''" class="max-h-80 w-full object-contain" />
            </div>
            <div class="space-y-4 text-sm">
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-[13px]">
                    <dt class="text-slate-400">Jenis</dt><dd class="font-semibold text-slate-700">{{ kindLabel[detail.item.kind] }}</dd>
                    <dt class="text-slate-400">Ukuran</dt><dd class="text-slate-700">{{ detail.item.width }}×{{ detail.item.height }} px</dd>
                    <dt class="text-slate-400">Berkas</dt><dd class="text-slate-700">{{ bytes(detail.item.bytes_stored) }} <span class="text-slate-400">(asli {{ bytes(detail.item.bytes_original) }})</span></dd>
                    <dt class="text-slate-400">Diunggah</dt><dd class="text-slate-700">{{ fmtDateTime(detail.item.created_at) }}</dd>
                    <dt class="text-slate-400">Dipakai</dt><dd class="text-slate-700">{{ detail.item.usage }} artikel</dd>
                </dl>
                <div v-if="can_manage || can_upload">
                    <label class="field-label">Teks alternatif (alt)</label>
                    <InputText v-model="altForm.alt" fluid maxlength="250" :invalid="!!altForm.errors.alt" />
                    <p v-if="altForm.errors.alt" class="field-error">{{ altForm.errors.alt }}</p>
                </div>
            </div>
        </div>
        <template #footer>
            <div class="flex w-full flex-wrap items-center justify-between gap-2">
                <div class="flex gap-2">
                    <Button label="Salin tautan" icon="pi pi-copy" severity="secondary" outlined size="small" @click="copyUrl(detail.item.url)" />
                    <Button v-if="can_manage" label="Hapus" icon="pi pi-trash" severity="danger" text size="small" @click="remove(detail.item)" />
                </div>
                <Button label="Simpan alt" icon="pi pi-check" size="small" :loading="altForm.processing" :disabled="!altForm.isDirty" @click="saveAlt" />
            </div>
        </template>
    </Dialog>

    <!-- Unggah -->
    <Dialog v-model:visible="up.open" modal header="Unggah gambar" :style="{ width: '36rem', maxWidth: '96vw' }">
        <div class="space-y-4">
            <div
                class="flex min-h-[11rem] cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-200 bg-slate-50 p-4 text-center transition hover:border-brand/50"
                @click="fileInput.click()"
                @dragover.prevent
                @drop.prevent="setFile($event.dataTransfer.files[0])"
            >
                <img v-if="up.preview" :src="up.preview" alt="" class="max-h-44 rounded-lg" />
                <template v-else>
                    <i class="pi pi-cloud-upload mb-2 text-3xl text-slate-300" />
                    <p class="text-[13px] font-semibold text-slate-600">Klik atau seret gambar ke sini</p>
                    <p class="hint">JPG, PNG, WebP, GIF, AVIF · maks 12 MB · otomatis menjadi WebP</p>
                </template>
            </div>
            <input ref="fileInput" type="file" class="hidden" accept="image/jpeg,image/png,image/webp,image/gif,image/avif" @change="setFile($event.target.files[0]); $event.target.value = ''" />

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label">Jenis gambar</label>
                    <Select v-model="up.kind" :options="kinds.slice(1)" option-label="label" option-value="value" fluid />
                </div>
                <div>
                    <label class="field-label">Nama dasar file</label>
                    <InputText v-model="up.base" fluid placeholder="mis. judul-artikel" />
                </div>
            </div>
            <div v-if="up.kind !== 'og'">
                <label class="field-label">Teks alternatif (alt)</label>
                <InputText v-model="up.alt" fluid maxlength="200" placeholder="Deskripsi singkat isi gambar" />
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <Button label="Batal" severity="secondary" outlined @click="up.open = false" />
                <Button label="Unggah" icon="pi pi-check" :disabled="!up.file" :loading="up.busy" @click="doUpload" />
            </div>
        </div>
    </Dialog>
</template>
