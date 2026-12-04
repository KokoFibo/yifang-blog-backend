<script setup>
import { reactive, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import { actionIcon, actionLabel, fmtDateTime, timeAgo } from '@/lib/format';

const props = defineProps({
    logs: { type: Object, required: true },
    filters: { type: Object, required: true },
});

const f = reactive({ q: props.filters.q });

function go(extra = {}) {
    router.get('/activity', { q: f.q, ...extra }, { preserveState: true, preserveScroll: true, replace: true, only: ['logs', 'filters'] });
}
let timer;
watch(() => f.q, () => { window.clearTimeout(timer); timer = window.setTimeout(() => go({ page: 1 }), 350); });
</script>

<template>
    <Head title="Aktivitas" />

    <PageHeader title="Log aktivitas" :subtitle="`${logs.total} catatan`" />

    <div class="card overflow-hidden">
        <div class="border-b border-slate-100 p-4">
            <IconField class="w-full sm:w-80"><InputIcon class="pi pi-search" /><InputText v-model="f.q" placeholder="Cari pengguna, aksi, atau ringkasan…" fluid /></IconField>
        </div>

        <DataTable
            :value="logs.data"
            lazy
            paginator
            :rows="logs.per_page"
            :first="(logs.page - 1) * logs.per_page"
            :total-records="logs.total"
            data-key="id"
            row-hover
            class="p-datatable-lg"
            @page="(e) => go({ page: e.page + 1 })"
        >
            <template #empty><p class="py-12 text-center text-slate-400">Tidak ada aktivitas.</p></template>
            <Column header="Waktu" style="width: 12rem">
                <template #body="{ data }">
                    <span class="block text-[13px] text-slate-700">{{ timeAgo(data.created_at) }}</span>
                    <span class="block text-xs text-slate-400">{{ fmtDateTime(data.created_at) }}</span>
                </template>
            </Column>
            <Column header="Pengguna" style="width: 12rem">
                <template #body="{ data }"><span class="font-semibold text-slate-800">{{ data.user_name ?? 'Sistem' }}</span></template>
            </Column>
            <Column header="Aksi" style="width: 17rem">
                <template #body="{ data }">
                    <span class="inline-flex items-center gap-2 text-[13px] text-slate-700">
                        <span class="grid h-7 w-7 place-items-center rounded-full bg-slate-100 text-[11px] text-slate-500"><i class="pi" :class="actionIcon(data.action)" /></span>
                        {{ actionLabel[data.action] ?? data.action }}
                    </span>
                </template>
            </Column>
            <Column header="Keterangan">
                <template #body="{ data }"><span class="text-[13px] text-slate-500">{{ data.summary ?? '—' }}</span></template>
            </Column>
        </DataTable>
    </div>
</template>
