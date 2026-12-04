<script setup>
defineOptions({ inheritAttrs: false });

import { useFlashToast } from '@/composables/useFlashToast';

useFlashToast();

const features = [
    { icon: 'pi-pen-to-square', title: 'Editor visual', text: 'Tulis artikel seperti di Word: gambar, tabel, dan warna.' },
    { icon: 'pi-language', title: 'Dua bahasa', text: 'Versi Indonesia dan Mandarin, lengkap dengan terjemahan AI.' },
    { icon: 'pi-bolt', title: 'Terbit instan', text: 'Satu klik, situs Yifang diperbarui secara otomatis.' },
];
</script>

<template>
    <Toast position="top-right" />

    <div class="grid min-h-screen lg:grid-cols-[1.05fr_1fr]">
        <!-- Panel merek -->
        <aside class="relative hidden overflow-hidden bg-gradient-to-br from-[#c62a27] via-[#a32120] to-[#5f1213] p-12 text-white lg:flex lg:flex-col lg:justify-between">
            <div class="pointer-events-none absolute -right-24 -top-24 h-96 w-96 rounded-full bg-white/10 blur-2xl" />
            <div class="pointer-events-none absolute -bottom-32 -left-20 h-96 w-96 rounded-full bg-black/20 blur-3xl" />
            <div class="pointer-events-none absolute inset-0 opacity-[0.07]" style="background-image: radial-gradient(circle at 1px 1px, #fff 1px, transparent 0); background-size: 22px 22px" />

            <div class="relative flex items-center gap-3">
                <span class="grid h-11 w-11 place-items-center rounded-xl bg-white text-xl font-extrabold text-brand shadow-lg">Y</span>
                <span class="text-lg font-bold tracking-tight">Yifang CMS</span>
            </div>

            <div class="relative max-w-md">
                <h2 class="text-4xl font-extrabold leading-tight tracking-tight">Kelola konten Yifang Group dengan mudah.</h2>
                <p class="mt-4 text-base leading-relaxed text-red-100/90">Satu tempat untuk menulis, menerjemahkan, dan menerbitkan artikel blog.</p>

                <ul class="mt-10 space-y-5">
                    <li v-for="f in features" :key="f.title" class="flex gap-4">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-white/15 backdrop-blur"><i class="pi" :class="f.icon" /></span>
                        <div>
                            <p class="font-semibold">{{ f.title }}</p>
                            <p class="text-sm text-red-100/80">{{ f.text }}</p>
                        </div>
                    </li>
                </ul>
            </div>

            <p class="relative text-xs text-red-100/70">© {{ new Date().getFullYear() }} Yifang Group</p>
        </aside>

        <!-- Formulir -->
        <main class="flex items-center justify-center px-5 py-10 sm:px-10">
            <div class="w-full max-w-[26rem]">
                <div class="mb-8 flex items-center gap-3 lg:hidden">
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-brand text-lg font-extrabold text-white">Y</span>
                    <span class="text-lg font-bold text-slate-900">Yifang CMS</span>
                </div>
                <slot />
            </div>
        </main>
    </div>
</template>
