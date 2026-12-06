<script setup>
import { computed } from 'vue';
import { useI18n } from '@/lib/i18n';

const props = defineProps({ value: { type: String, default: '' } });
const { t } = useI18n();

const rules = computed(() => [
    { ok: props.value.length >= 10, label: t('Minimum 10 characters') },
    { ok: /[A-Za-z]/.test(props.value), label: t('Contains a letter') },
    { ok: /\d/.test(props.value), label: t('Contains a number') },
]);
</script>

<template>
    <ul class="mt-2 grid gap-1 text-xs">
        <li v-for="r in rules" :key="r.label" class="flex items-center gap-2" :class="r.ok ? 'text-emerald-600' : 'text-slate-400'">
            <i class="pi" :class="r.ok ? 'pi-check-circle' : 'pi-circle'" />
            {{ r.label }}
        </li>
    </ul>
</template>
