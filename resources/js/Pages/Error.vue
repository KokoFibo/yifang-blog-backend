<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ status: { type: Number, default: 500 } });

const info = computed(
    () =>
        ({
            403: { icon: 'pi-lock', title: 'Akses ditolak', text: 'Anda tidak punya izin untuk membuka halaman ini.' },
            404: { icon: 'pi-search', title: 'Halaman tidak ditemukan', text: 'Halaman yang Anda cari tidak ada atau sudah dipindahkan.' },
            503: { icon: 'pi-wrench', title: 'Sedang dalam perawatan', text: 'Layanan sedang diperbarui. Coba lagi beberapa saat lagi.' },
        })[props.status] ?? { icon: 'pi-exclamation-triangle', title: 'Terjadi kesalahan', text: 'Terjadi kesalahan di server. Tim kami sudah dicatat; silakan coba lagi.' }
);
</script>

<template>
    <Head :title="info.title" />

    <div class="text-center sm:text-left">
        <div class="mx-auto grid h-16 w-16 place-items-center rounded-2xl bg-red-50 text-3xl text-brand sm:mx-0"><i class="pi" :class="info.icon" /></div>
        <p class="mt-6 text-sm font-bold uppercase tracking-widest text-brand">Error {{ status }}</p>
        <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-slate-900">{{ info.title }}</h1>
        <p class="mt-3 text-[15px] leading-relaxed text-slate-500">{{ info.text }}</p>
        <Link href="/" class="mt-8 inline-flex">
            <Button label="Kembali ke dashboard" icon="pi pi-home" />
        </Link>
    </div>
</template>
