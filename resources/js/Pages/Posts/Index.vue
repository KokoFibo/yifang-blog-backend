<script setup>
import { computed, reactive, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import PageHeader from '@/Components/PageHeader.vue';
import { usePermission } from '@/composables/usePermission';
import { fmtDate, previewUrl, timeAgo } from '@/lib/format';
import { useI18n } from '@/lib/i18n';

const props = defineProps({
    posts: { type: Object, required: true },
    filters: { type: Object, required: true },
    categories: { type: Array, required: true },
});

const page = usePage();
const confirm = useConfirm();
const { can } = usePermission();
const { t, locale } = useI18n();
const frontendUrl = computed(() => page.props.app.frontendUrl);

const f = reactive({
    q: props.filters.q,
    lang: props.filters.lang,
    status: props.filters.status,
    category: props.filters.category,
    pub_date: props.filters.pub_date,
});

const langOptions = computed(() => [
    { label: t('All languages'), value: '' },
    { label: `${t('English')} (/en)`, value: 'en' },
    { label: `${t('Chinese')} (/zh)`, value: 'zh' },
]);
const statusOptions = computed(() => [
    { label: t('All statuses'), value: '' },
    { label: t('Published'), value: 'published' },
    { label: t('Draft'), value: 'draft' },
]);
const categoryOptions = computed(() => [
    { label: t('All categories'), value: '' },
    ...props.categories.map((category) => ({
        label: (locale.value === 'zh' ? category.name_zh : category.name_en) || category.name_en || category.name_zh,
        value: String(category.id),
    })),
]);

function go(extra = {}) {
    router.get(
        '/posts',
        {
            q: f.q,
            lang: f.lang,
            status: f.status,
            category: f.category || '',
            pub_date: f.pub_date || '',
            sort: props.filters.sort,
            order: props.filters.order,
            ...extra,
        },
        { preserveState: true, preserveScroll: true, replace: true, only: ['posts', 'filters'] }
    );
}

let timer;
watch(
    () => f.q,
    () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(() => go({ page: 1 }), 350);
    }
);
watch(
    () => [f.lang, f.status, f.category, f.pub_date],
    () => go({ page: 1 })
);

const sortOrder = computed(() => (props.filters.order === 'asc' ? 1 : -1));

function onSort(e) {
    go({ sort: e.sortField, order: e.sortOrder === 1 ? 'asc' : 'desc', page: 1 });
}
function onPage(e) {
    go({ page: e.page + 1, per_page: e.rows });
}

function remove(post) {
    confirm.require({
        header: t('Delete article?'),
        message: `"${post.title}" ${t('The translation pair will not be deleted.')}`,
        icon: 'pi pi-trash',
        rejectProps: { label: t('Cancel'), severity: 'secondary', outlined: true },
        acceptProps: { label: t('Delete'), severity: 'danger' },
        accept: () => router.delete(`/posts/${post.id}`, { preserveScroll: true }),
    });
}

const siteUrl = (p) => `${frontendUrl.value}/${p.lang}/blogs/${p.slug}/`;
</script>

<template>
    <Head :title="t('Articles')" />

    <PageHeader :title="t('Articles')" :subtitle="`${posts.total} ${t('Articles')}`">
        <Link v-if="can('posts.create')" href="/posts/create?lang=en"><Button :label="t('New English article')" icon="pi pi-plus" /></Link>
        <Link v-if="can('posts.create')" href="/posts/create?lang=zh"><Button :label="t('New Chinese article')" icon="pi pi-language" severity="secondary" outlined /></Link>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
            <IconField class="w-full sm:w-72">
                <InputIcon class="pi pi-search" />
                <InputText v-model="f.q" :placeholder="t('Search title or slug…')" fluid />
            </IconField>
            <Select v-model="f.lang" :options="langOptions" option-label="label" option-value="value" class="w-full sm:w-56" />
            <Select v-model="f.status" :options="statusOptions" option-label="label" option-value="value" class="w-full sm:w-40" />
            <Select v-model="f.category" :options="categoryOptions" option-label="label" option-value="value" class="w-full sm:w-52" />
            <label class="flex w-full flex-col gap-1 sm:w-44">
                <span class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">{{ t('Published date') }}</span>
                <InputText v-model="f.pub_date" type="date" fluid />
            </label>
        </div>

        <Paginator
            :rows="posts.per_page"
            :first="(posts.page - 1) * posts.per_page"
            :total-records="posts.total"
            :rows-per-page-options="[5, 10]"
            class="border-b border-slate-100 px-4 py-2"
            @page="onPage"
        />

        <DataTable
            :value="posts.data"
            lazy
            :sort-field="filters.sort"
            :sort-order="sortOrder"
            data-key="id"
            row-hover
            scrollable
            table-style="min-width: 68rem"
            class="p-datatable-lg"
            @page="onPage"
            @sort="onSort"
        >
            <template #empty>
                <div class="py-14 text-center">
                    <i class="pi pi-inbox mb-3 text-4xl text-slate-300" />
                    <p class="text-slate-500">{{ t('No matching articles.') }}</p>
                </div>
            </template>

            <Column field="title" :header="t('Articles')" sortable style="min-width: 22rem">
                <template #body="{ data }">
                    <div class="flex items-center gap-3">
                        <div class="h-12 w-[4.5rem] shrink-0 overflow-hidden rounded-lg bg-slate-100">
                            <img v-if="data.cover_url" :src="previewUrl(data.cover_url, frontendUrl)" alt="" loading="lazy" class="h-full w-full object-cover" />
                            <div v-else class="grid h-full w-full place-items-center text-slate-300"><i class="pi pi-image" /></div>
                        </div>
                        <div class="min-w-0">
                            <Link v-if="data.can_edit" :href="`/posts/${data.id}/edit`" class="block truncate text-[14px] font-bold text-slate-800 hover:text-brand">{{ data.title || t('Untitled') }}</Link>
                            <span v-else class="block truncate text-[14px] font-bold text-slate-800">{{ data.title }}</span>
                            <span class="block truncate text-xs text-slate-400">/{{ data.lang }}/blogs/{{ data.slug }}</span>
                        </div>
                    </div>
                </template>
            </Column>

            <Column field="lang" :header="t('Language')" sortable style="width: 10rem">
                <template #body="{ data }">
                    <div class="flex items-center gap-1.5">
                        <Tag :value="data.lang === 'zh' ? t('Chinese') : t('English')" severity="secondary" />
                        <i v-if="data.has_pair" class="pi pi-link text-xs text-emerald-500" v-tooltip.top="t('Translations paired')" />
                    </div>
                </template>
            </Column>

            <Column :header="t('Categories')" style="width: 10rem">
                <template #body="{ data }"><span class="text-[13px] text-slate-600">{{ data.category ?? '—' }}</span></template>
            </Column>

            <Column field="status" :header="t('Status')" sortable style="width: 8rem">
                <template #body="{ data }"><Tag :value="data.status === 'published' ? t('Published') : t('Draft')" :severity="data.status === 'published' ? 'success' : 'warn'" rounded /></template>
            </Column>

            <Column field="pub_date" :header="t('Published date')" sortable style="width: 11rem">
                <template #body="{ data }">
                    <span class="block text-[13px] text-slate-700">{{ fmtDate(data.pub_date) }}</span>
                    <span class="block text-xs text-slate-400">{{ t('Updated') }} {{ timeAgo(data.updated_at) }} · {{ data.updater ?? data.creator ?? '—' }}</span>
                </template>
            </Column>

            <Column header="" style="width: 8.5rem">
                <template #body="{ data }">
                    <div class="flex justify-end gap-0.5">
                        <a v-if="data.status === 'published'" :href="siteUrl(data)" target="_blank" rel="noopener">
                            <Button icon="pi pi-external-link" text rounded severity="secondary" size="small" v-tooltip.top="t('View on site')" />
                        </a>
                        <Link v-if="data.can_edit" :href="`/posts/${data.id}/edit`">
                            <Button icon="pi pi-pencil" text rounded severity="secondary" size="small" v-tooltip.top="t('Edit')" />
                        </Link>
                        <Button v-if="data.can_delete" icon="pi pi-trash" text rounded severity="danger" size="small" v-tooltip.top="t('Delete')" @click="remove(data)" />
                    </div>
                </template>
            </Column>
        </DataTable>
    </div>
</template>
