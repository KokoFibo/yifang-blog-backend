<script setup>
import { reactive, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import { actionIcon, actionLabel, fmtDateTime, timeAgo } from '@/lib/format';
import { useI18n } from '@/lib/i18n';

const props = defineProps({
    logs: { type: Object, required: true },
    filters: { type: Object, required: true },
});

const f = reactive({ q: props.filters.q });
const { t } = useI18n();

function go(extra = {}) {
    router.get('/activity', { q: f.q, per_page: logs.per_page, ...extra }, { preserveState: true, preserveScroll: true, replace: true, only: ['logs', 'filters'] });
}
let timer;
watch(() => f.q, () => { window.clearTimeout(timer); timer = window.setTimeout(() => go({ page: 1 }), 350); });
</script>

<template>
    <Head :title="t('Activity')" />

    <PageHeader :title="t('Activity log')" :subtitle="`${logs.total} ${t('records')}`" />

    <div class="card overflow-hidden">
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
            <IconField class="w-full sm:w-80"><InputIcon class="pi pi-search" /><InputText v-model="f.q" :placeholder="t('Search user, action, or summary…')" fluid /></IconField>
            <div class="flex items-center gap-2 sm:ml-auto">
                <span class="text-xs text-slate-400">{{ t('Per page') }}</span>
                <Select :model-value="logs.per_page" :options="[5, 10]" class="w-24" @update:model-value="(rows) => go({ page: 1, per_page: rows })" />
            </div>
        </div>

        <DataTable
            :value="logs.data"
            lazy
            paginator
            :rows="logs.per_page"
            :first="(logs.page - 1) * logs.per_page"
            :total-records="logs.total"
            :rows-per-page-options="[5, 10]"
            paginator-template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink"
            data-key="id"
            row-hover
            scrollable
            table-style="min-width: 52rem"
            class="p-datatable-lg"
            @page="(e) => go({ page: e.page + 1 })"
        >
            <template #empty><p class="py-12 text-center text-slate-400">{{ t('No activity.') }}</p></template>
            <Column :header="t('Time')" style="width: 12rem">
                <template #body="{ data }">
                    <span class="block text-[13px] text-slate-700">{{ timeAgo(data.created_at) }}</span>
                    <span class="block text-xs text-slate-400">{{ fmtDateTime(data.created_at) }}</span>
                </template>
            </Column>
            <Column :header="t('Users')" style="width: 12rem">
                <template #body="{ data }"><span class="font-semibold text-slate-800">{{ data.user_name ?? t('System') }}</span></template>
            </Column>
            <Column :header="t('Action')" style="width: 17rem">
                <template #body="{ data }">
                    <span class="inline-flex items-center gap-2 text-[13px] text-slate-700">
                        <span class="grid h-7 w-7 place-items-center rounded-full bg-slate-100 text-[11px] text-slate-500"><i class="pi" :class="actionIcon(data.action)" /></span>
                        {{ actionLabel(data.action) }}
                    </span>
                </template>
            </Column>
            <Column :header="t('Description')">
                <template #body="{ data }"><span class="text-[13px] text-slate-500">{{ data.summary ?? '—' }}</span></template>
            </Column>
        </DataTable>
    </div>
</template>
