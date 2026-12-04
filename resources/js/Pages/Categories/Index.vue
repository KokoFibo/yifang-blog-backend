<script setup>
import { reactive, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import PageHeader from '@/Components/PageHeader.vue';

defineProps({ categories: { type: Array, required: true } });

const confirm = useConfirm();
const dialog = reactive({ open: false, id: null });
const form = useForm({ name_en: '', name_zh: '' });
const filter = ref('');

function openNew() {
    dialog.id = null;
    form.defaults({ name_en: '', name_zh: '' });
    form.reset();
    form.clearErrors();
    dialog.open = true;
}
function openEdit(c) {
    dialog.id = c.id;
    form.defaults({ name_en: c.name_en ?? '', name_zh: c.name_zh ?? '' });
    form.reset();
    form.clearErrors();
    dialog.open = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (dialog.open = false) };
    if (dialog.id) form.put(`/categories/${dialog.id}`, opts);
    else form.post('/categories', opts);
}
function remove(c) {
    confirm.require({
        header: 'Hapus kategori?',
        message: `Kategori "${c.name_en || c.name_zh}" akan dihapus.`,
        icon: 'pi pi-trash',
        rejectProps: { label: 'Batal', severity: 'secondary', outlined: true },
        acceptProps: { label: 'Hapus', severity: 'danger' },
        accept: () => router.delete(`/categories/${c.id}`, { preserveScroll: true }),
    });
}
</script>

<template>
    <Head title="Kategori" />

    <PageHeader title="Kategori" subtitle="Kelompokkan artikel agar mudah ditemukan pembaca.">
        <Button label="Kategori baru" icon="pi pi-plus" @click="openNew" />
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="border-b border-slate-100 p-4">
            <IconField class="w-full sm:w-72"><InputIcon class="pi pi-search" /><InputText v-model="filter" placeholder="Cari kategori…" fluid /></IconField>
        </div>
        <DataTable :value="categories" :global-filter-fields="['name_en', 'name_zh', 'slug']" :filters="{ global: { value: filter, matchMode: 'contains' } }" paginator :rows="15" data-key="id" row-hover class="p-datatable-lg">
            <template #empty><p class="py-12 text-center text-slate-400">Belum ada kategori.</p></template>
            <Column field="name_en" header="Indonesia / Inggris" sortable>
                <template #body="{ data }"><span class="font-semibold text-slate-800">{{ data.name_en || '—' }}</span></template>
            </Column>
            <Column field="name_zh" header="Mandarin" sortable>
                <template #body="{ data }"><span class="text-slate-700">{{ data.name_zh || '—' }}</span></template>
            </Column>
            <Column field="slug" header="Slug"><template #body="{ data }"><code class="text-xs text-slate-400">{{ data.slug }}</code></template></Column>
            <Column field="posts_count" header="Artikel" sortable style="width: 7rem"><template #body="{ data }"><Tag :value="String(data.posts_count)" severity="secondary" rounded /></template></Column>
            <Column header="" style="width: 7rem">
                <template #body="{ data }">
                    <div class="flex justify-end gap-0.5">
                        <Button icon="pi pi-pencil" text rounded severity="secondary" size="small" @click="openEdit(data)" />
                        <Button icon="pi pi-trash" text rounded severity="danger" size="small" @click="remove(data)" />
                    </div>
                </template>
            </Column>
        </DataTable>
    </div>

    <Dialog v-model:visible="dialog.open" modal :header="dialog.id ? 'Ubah kategori' : 'Kategori baru'" :style="{ width: '28rem', maxWidth: '94vw' }">
        <form class="space-y-4" @submit.prevent="save">
            <div>
                <label class="field-label">Nama (Indonesia / Inggris)</label>
                <InputText v-model="form.name_en" fluid maxlength="60" autofocus placeholder="mis. Manufaktur" :invalid="!!form.errors.name_en" />
                <p v-if="form.errors.name_en" class="field-error">{{ form.errors.name_en }}</p>
            </div>
            <div>
                <label class="field-label">Nama (Mandarin)</label>
                <InputText v-model="form.name_zh" fluid maxlength="60" placeholder="mis. 制造业" :invalid="!!form.errors.name_zh" />
                <p v-if="form.errors.name_zh" class="field-error">{{ form.errors.name_zh }}</p>
            </div>
            <p class="hint">Isi minimal satu. Artikel versi Indonesia memakai nama pertama, versi Mandarin memakai nama kedua.</p>
            <div class="flex justify-end gap-2 pt-2">
                <Button type="button" label="Batal" severity="secondary" outlined @click="dialog.open = false" />
                <Button type="submit" label="Simpan" icon="pi pi-check" :loading="form.processing" />
            </div>
        </form>
    </Dialog>
</template>
