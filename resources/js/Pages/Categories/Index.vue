<script setup>
import { reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import PageHeader from '@/Components/PageHeader.vue';
import { useI18n } from '@/lib/i18n';
import { useNotify } from '@/composables/useNotify';
import { post } from '@/lib/http';

const props = defineProps({
    categories: { type: Array, required: true },
    ai_available: { type: Boolean, default: false },
});

const confirm = useConfirm();
const notify = useNotify();
const { t } = useI18n();
const dialog = reactive({ open: false, id: null });
const form = useForm({ name_en: '', name_zh: '' });
const filter = ref('');
const perPage = ref(10);
const first = ref(0);
const aiBusy = reactive({ enToZh: false, zhToEn: false });
watch(filter, () => (first.value = 0));

async function translateName(source, target) {
    const name = String(form[source === 'en' ? 'name_en' : 'name_zh'] ?? '').trim();
    if (!name) return notify.warn(t('Enter a category name first.'));
    const busyKey = source === 'en' ? 'enToZh' : 'zhToEn';
    aiBusy[busyKey] = true;
    try {
        const result = await post('/ajax/ai/category', { name, source, target });
        form[target === 'zh' ? 'name_zh' : 'name_en'] = result.name;
    } catch (e) {
        notify.err(e, t('Category translation failed'));
    } finally {
        aiBusy[busyKey] = false;
    }
}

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
        header: t('Delete category?'),
        message: `"${c.name_en || c.name_zh}"`,
        icon: 'pi pi-trash',
        rejectProps: { label: t('Cancel'), severity: 'secondary', outlined: true },
        acceptProps: { label: t('Delete'), severity: 'danger' },
        accept: () => router.delete(`/categories/${c.id}`, { preserveScroll: true }),
    });
}
</script>

<template>
    <Head :title="t('Categories')" />

    <PageHeader :title="t('Categories')" :subtitle="t('Manage blog categories in both languages.')">
        <Button :label="t('New category')" icon="pi pi-plus" @click="openNew" />
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
            <IconField class="w-full sm:w-72"><InputIcon class="pi pi-search" /><InputText v-model="filter" :placeholder="t('Search categories…')" fluid /></IconField>
            <div class="flex items-center gap-2 sm:ml-auto">
                <span class="text-xs text-slate-400">{{ t('Per page') }}</span>
                <Select :model-value="perPage" :options="[5, 10]" class="w-24" @update:model-value="(v) => { perPage = v; first = 0; }" />
            </div>
        </div>
        <DataTable :value="categories" :global-filter-fields="['name_en', 'name_zh', 'slug']" :filters="{ global: { value: filter, matchMode: 'contains' } }" paginator :rows="perPage" :first="first" :rows-per-page-options="[5, 10]" paginator-template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink" data-key="id" row-hover scrollable table-style="min-width: 42rem" class="p-datatable-lg" @page="(e) => (first = e.first)">
            <template #empty><p class="py-12 text-center text-slate-400">{{ t('No categories yet.') }}</p></template>
            <Column field="name_en" :header="t('English')" sortable>
                <template #body="{ data }"><span class="font-semibold text-slate-800">{{ data.name_en || '—' }}</span></template>
            </Column>
            <Column field="name_zh" :header="t('Chinese')" sortable>
                <template #body="{ data }"><span class="text-slate-700">{{ data.name_zh || '—' }}</span></template>
            </Column>
            <Column field="slug" header="Slug"><template #body="{ data }"><code class="text-xs text-slate-400">{{ data.slug }}</code></template></Column>
            <Column field="posts_count" :header="t('Articles')" sortable style="width: 7rem"><template #body="{ data }"><Tag :value="String(data.posts_count)" severity="secondary" rounded /></template></Column>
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

    <Dialog v-model:visible="dialog.open" modal :header="dialog.id ? t('Edit category') : t('New category')" :style="{ width: '28rem', maxWidth: '94vw' }">
        <form class="space-y-4" @submit.prevent="save">
            <div>
                <div class="mb-1.5 flex items-center justify-between gap-3">
                    <label class="field-label !mb-0">{{ t('English name') }}</label>
                    <button v-if="props.ai_available" type="button" class="text-xs font-semibold text-brand hover:underline disabled:opacity-50" :disabled="aiBusy.enToZh" @click="translateName('en', 'zh')">
                        {{ aiBusy.enToZh ? t('Translating…') : t('Translate with AI') }}
                    </button>
                </div>
                <InputText v-model="form.name_en" fluid maxlength="60" autofocus :placeholder="t('e.g. Manufacturing')" :invalid="!!form.errors.name_en" />
                <p v-if="form.errors.name_en" class="field-error">{{ form.errors.name_en }}</p>
            </div>
            <div>
                <div class="mb-1.5 flex items-center justify-between gap-3">
                    <label class="field-label !mb-0">{{ t('Chinese name') }}</label>
                    <button v-if="props.ai_available" type="button" class="text-xs font-semibold text-brand hover:underline disabled:opacity-50" :disabled="aiBusy.zhToEn" @click="translateName('zh', 'en')">
                        {{ aiBusy.zhToEn ? t('Translating…') : t('Translate with AI') }}
                    </button>
                </div>
                <InputText v-model="form.name_zh" fluid maxlength="60" placeholder="例如 制造业" :invalid="!!form.errors.name_zh" />
                <p v-if="form.errors.name_zh" class="field-error">{{ form.errors.name_zh }}</p>
            </div>
            <p class="hint">{{ t('Both language names are required and saved in the same category record.') }}</p>
            <div class="flex justify-end gap-2 pt-2">
                <Button type="button" :label="t('Cancel')" severity="secondary" outlined @click="dialog.open = false" />
                <Button type="submit" :label="t('Save')" icon="pi pi-check" :loading="form.processing" :disabled="!form.name_en.trim() || !form.name_zh.trim()" />
            </div>
        </form>
    </Dialog>
</template>
