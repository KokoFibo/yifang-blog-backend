<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from '@/lib/i18n';

const props = defineProps({ status: { type: Number, default: 500 } });
const { t } = useI18n();

const info = computed(
    () =>
        ({
            403: { icon: 'pi-lock', title: t('Access denied'), text: t('You do not have permission to open this page.') },
            404: { icon: 'pi-search', title: t('Page not found'), text: t('The page does not exist or has moved.') },
            503: { icon: 'pi-wrench', title: t('Under maintenance'), text: t('The service is being updated. Try again shortly.') },
        })[props.status] ?? { icon: 'pi-exclamation-triangle', title: t('Something went wrong'), text: t('A server error occurred. Please try again.') }
);
</script>

<template>
    <Head :title="info.title" />

    <div class="text-center sm:text-left">
        <div class="mx-auto grid h-16 w-16 place-items-center rounded-2xl bg-red-50 text-3xl text-brand sm:mx-0"><i class="pi" :class="info.icon" /></div>
        <p class="mt-6 text-sm font-bold uppercase tracking-widest text-brand">Error {{ status }}</p>
        <h1 class="mt-2 text-3xl font-normal tracking-tight text-slate-900">{{ info.title }}</h1>
        <p class="mt-3 text-[15px] leading-relaxed text-slate-500">{{ info.text }}</p>
        <Link href="/" class="mt-8 inline-flex">
            <Button :label="t('Back to dashboard')" icon="pi pi-home" />
        </Link>
    </div>
</template>
