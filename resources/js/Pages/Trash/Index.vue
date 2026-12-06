<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import PageHeader from '@/Components/PageHeader.vue';
import { fmtDateTime, timeAgo } from '@/lib/format';
import { useI18n } from '@/lib/i18n';

const props = defineProps({
    articles: { type: Array, required: true },
    images: { type: Array, required: true },
    abilities: { type: Object, required: true },
});

const confirm = useConfirm();
const { t } = useI18n();
const tab = ref(props.abilities.articles ? 'articles' : 'images');

function restoreArticle(article) {
    router.put(`/trash/posts/${article.id}/restore`, {}, { preserveScroll: true });
}

function purgeArticle(article) {
    confirm.require({
        header: t('Delete article permanently?'),
        message: t('This article will be removed permanently. Images used only by this article will also be removed from storage. Shared images remain.'),
        icon: 'pi pi-exclamation-triangle',
        rejectProps: { label: t('Cancel'), severity: 'secondary', outlined: true },
        acceptProps: { label: t('Delete permanently'), severity: 'danger' },
        accept: () => router.delete(`/trash/posts/${article.id}`, { preserveScroll: true }),
    });
}

function restoreImage(image) {
    router.put(`/trash/media/${image.id}/restore`, {}, { preserveScroll: true });
}

function purgeImage(image) {
    confirm.require({
        header: t('Delete image permanently?'),
        message: t('The main image and all responsive variants will be deleted from database and storage.'),
        icon: 'pi pi-exclamation-triangle',
        rejectProps: { label: t('Cancel'), severity: 'secondary', outlined: true },
        acceptProps: { label: t('Delete permanently'), severity: 'danger' },
        accept: () => router.delete(`/trash/media/${image.id}`, { preserveScroll: true }),
    });
}
</script>

<template>
    <Head :title="t('Trash')" />

    <PageHeader :title="t('Trash')" :subtitle="t('Restore temporarily deleted content or remove it permanently.')" />

    <div class="card overflow-hidden">
        <Tabs v-model:value="tab">
            <TabList>
                <Tab v-if="abilities.articles" value="articles">
                    <i class="pi pi-file-edit mr-2" />{{ t('Articles') }}
                    <span class="ml-1 text-slate-400">({{ articles.length }})</span>
                </Tab>
                <Tab v-if="abilities.media" value="images">
                    <i class="pi pi-images mr-2" />{{ t('Images') }}
                    <span class="ml-1 text-slate-400">({{ images.length }})</span>
                </Tab>
            </TabList>

            <TabPanels class="!px-0 !pb-0">
                <TabPanel value="articles">
                    <DataTable :value="articles" data-key="id" row-hover scrollable table-style="min-width: 58rem">
                        <template #empty><p class="py-12 text-center text-slate-400">{{ t('Article trash is empty.') }}</p></template>
                        <Column :header="t('Article')" style="min-width: 22rem">
                            <template #body="{ data }">
                                <div class="flex items-center gap-3">
                                    <div class="h-12 w-[4.5rem] shrink-0 overflow-hidden rounded-lg bg-slate-100">
                                        <img v-if="data.cover_url" :src="data.cover_url" alt="" class="h-full w-full object-cover" />
                                        <div v-else class="grid h-full w-full place-items-center text-slate-300"><i class="pi pi-image" /></div>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="truncate text-[14px] font-bold text-slate-800">{{ data.title }}</p>
                                        <p class="truncate text-xs text-slate-400">/{{ data.lang }}/blogs/{{ data.slug }}</p>
                                    </div>
                                </div>
                            </template>
                        </Column>
                        <Column :header="t('Language')" style="width: 8rem">
                            <template #body="{ data }"><Tag :value="data.lang === 'zh' ? t('Chinese') : t('English')" severity="secondary" /></template>
                        </Column>
                        <Column field="category" :header="t('Category')" style="width: 12rem" />
                        <Column field="deleted_at" :header="t('Deleted')" style="width: 12rem">
                            <template #body="{ data }">
                                <span class="block text-[13px] text-slate-700">{{ fmtDateTime(data.deleted_at) }}</span>
                                <span class="text-xs text-slate-400">{{ timeAgo(data.deleted_at) }}</span>
                            </template>
                        </Column>
                        <Column :header="t('Actions')" style="width: 18rem">
                            <template #body="{ data }">
                                <div class="flex justify-end gap-1">
                                    <Button :label="t('Restore')" icon="pi pi-replay" size="small" severity="secondary" outlined @click="restoreArticle(data)" />
                                    <Button v-if="abilities.permanent" :label="t('Delete permanently')" icon="pi pi-trash" size="small" severity="danger" outlined @click="purgeArticle(data)" />
                                </div>
                            </template>
                        </Column>
                    </DataTable>
                </TabPanel>

                <TabPanel value="images">
                    <DataTable :value="images" data-key="id" row-hover scrollable table-style="min-width: 54rem">
                        <template #empty><p class="py-12 text-center text-slate-400">{{ t('Image trash is empty.') }}</p></template>
                        <Column :header="t('Image')" style="min-width: 22rem">
                            <template #body="{ data }">
                                <div class="flex items-center gap-3">
                                    <img :src="data.url" :alt="data.alt ?? ''" class="h-14 w-20 rounded-lg bg-slate-100 object-cover" />
                                    <div class="min-w-0">
                                        <p class="truncate text-[13px] font-semibold text-slate-800">{{ data.alt || '—' }}</p>
                                        <p class="truncate text-xs text-slate-400">{{ data.storage_key }}</p>
                                    </div>
                                </div>
                            </template>
                        </Column>
                        <Column field="kind" :header="t('Type')" style="width: 8rem">
                            <template #body="{ data }"><Tag :value="data.kind" severity="secondary" /></template>
                        </Column>
                        <Column field="usage" :header="t('Usage')" style="width: 10rem">
                            <template #body="{ data }">
                                <Tag :value="data.usage ? t('{count} article(s)', { count: data.usage }) : t('Unused')" :severity="data.usage ? 'warn' : 'success'" />
                            </template>
                        </Column>
                        <Column field="deleted_at" :header="t('Deleted')" style="width: 12rem">
                            <template #body="{ data }">
                                <span class="block text-[13px] text-slate-700">{{ fmtDateTime(data.deleted_at) }}</span>
                                <span class="text-xs text-slate-400">{{ timeAgo(data.deleted_at) }}</span>
                            </template>
                        </Column>
                        <Column :header="t('Actions')" style="width: 18rem">
                            <template #body="{ data }">
                                <div class="flex justify-end gap-1">
                                    <Button :label="t('Restore')" icon="pi pi-replay" size="small" severity="secondary" outlined @click="restoreImage(data)" />
                                    <Button v-if="abilities.permanent" :label="t('Delete permanently')" icon="pi pi-trash" size="small" severity="danger" outlined :disabled="data.usage > 0" @click="purgeImage(data)" />
                                </div>
                            </template>
                        </Column>
                    </DataTable>
                </TabPanel>
            </TabPanels>
        </Tabs>
    </div>
</template>
