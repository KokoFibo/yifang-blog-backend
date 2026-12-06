<script setup>
import { router } from '@inertiajs/vue3';
import { useI18n } from '@/lib/i18n';

const { locale } = useI18n();
const options = [
    { label: 'EN', value: 'en' },
    { label: '中文', value: 'zh' },
];

function change(value) {
    if (value === locale.value) return;
    router.post('/locale', { locale: value }, { preserveScroll: true, preserveState: false });
}
</script>

<template>
    <SelectButton
        :model-value="locale"
        :options="options"
        option-label="label"
        option-value="value"
        :allow-empty="false"
        size="small"
        aria-label="Language / 语言"
        @update:model-value="change"
    />
</template>
