<script setup>
defineOptions({ inheritAttrs: false });

import { useFlashToast } from '@/composables/useFlashToast';
import { useI18n } from '@/lib/i18n';
import LanguageSwitcher from '@/Components/LanguageSwitcher.vue';

useFlashToast();
const { t } = useI18n();

const features = [
    { icon: 'pi-pen-to-square', title: 'Visual editor', text: 'Write articles with images, tables, and colors.' },
    { icon: 'pi-language', title: 'Two languages', text: 'English and Chinese, with AI-assisted translation.' },
    { icon: 'pi-bolt', title: 'Publish instantly', text: 'One click rebuilds the Yifang website.' },
];
</script>

<template>
    <Toast position="top-right" />
    <div class="fixed right-4 top-4 z-50"><LanguageSwitcher /></div>

    <div class="grid min-h-screen lg:grid-cols-[1.05fr_1fr]">
        <!-- Panel merek -->
        <aside class="relative hidden overflow-hidden bg-gradient-to-br from-[#c62a27] via-[#a32120] to-[#5f1213] p-12 text-white lg:flex lg:flex-col lg:justify-between">
            <div class="pointer-events-none absolute -right-24 -top-24 h-96 w-96 rounded-full bg-white/10 blur-2xl" />
            <div class="pointer-events-none absolute -bottom-32 -left-20 h-96 w-96 rounded-full bg-black/20 blur-3xl" />
            <div class="pointer-events-none absolute inset-0 opacity-[0.07]" style="background-image: radial-gradient(circle at 1px 1px, #fff 1px, transparent 0); background-size: 22px 22px" />

            <div class="relative flex items-center gap-3">
                <span class="grid h-11 w-11 place-items-center rounded-xl bg-white text-xl font-normal text-brand shadow-lg">Y</span>
                <span class="text-lg font-normal tracking-tight">Yifang Blog</span>
            </div>

            <div class="relative max-w-md">
                <h2 class="text-4xl font-normal leading-tight tracking-tight">{{ t('Manage Yifang Group content with ease.') }}</h2>
                <p class="mt-4 text-base leading-relaxed text-red-100/90">{{ t('One place to write, translate, and publish blog articles.') }}</p>

                <ul class="mt-10 space-y-5">
                    <li v-for="f in features" :key="f.title" class="flex gap-4">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-white/15 backdrop-blur"><i class="pi" :class="f.icon" /></span>
                        <div>
                            <p class="font-semibold">{{ t(f.title) }}</p>
                            <p class="text-sm text-red-100/80">{{ t(f.text) }}</p>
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
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-brand text-lg font-normal text-white">Y</span>
                    <span class="text-lg font-normal text-slate-900">Yifang Blog</span>
                </div>
                <slot />
            </div>
        </main>
    </div>
</template>
