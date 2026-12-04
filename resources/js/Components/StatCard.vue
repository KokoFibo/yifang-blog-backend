<script setup>
defineProps({
    label: { type: String, required: true },
    value: { type: [Number, String], required: true },
    icon: { type: String, required: true },
    tone: { type: String, default: 'brand' },
    hint: { type: String, default: '' },
});

const tones = {
    brand: 'bg-red-50 text-brand',
    green: 'bg-emerald-50 text-emerald-600',
    amber: 'bg-amber-50 text-amber-600',
    blue: 'bg-sky-50 text-sky-600',
    violet: 'bg-violet-50 text-violet-600',
};
</script>

<template>
    <div class="card card-pad flex items-center gap-4">
        <div class="grid h-12 w-12 shrink-0 place-items-center rounded-xl text-xl" :class="tones[tone] ?? tones.brand">
            <i class="pi" :class="icon" />
        </div>
        <div class="min-w-0">
            <p class="text-[13px] font-medium text-slate-500">{{ label }}</p>
            <p class="text-2xl font-extrabold leading-tight text-slate-900">{{ value }}</p>
            <p v-if="hint" class="truncate text-xs text-slate-400">{{ hint }}</p>
        </div>
    </div>
</template>
