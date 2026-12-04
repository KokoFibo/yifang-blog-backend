<script setup>
import { computed } from 'vue';

const props = defineProps({ value: { type: String, default: '' } });

const rules = computed(() => [
    { ok: props.value.length >= 10, label: 'Minimal 10 karakter' },
    { ok: /[A-Za-z]/.test(props.value), label: 'Mengandung huruf' },
    { ok: /\d/.test(props.value), label: 'Mengandung angka' },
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
