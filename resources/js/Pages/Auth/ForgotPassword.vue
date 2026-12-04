<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({ sent: { type: Boolean, default: false } });

const form = useForm({ email: '' });

function submit() {
    form.post('/forgot-password', { preserveScroll: true });
}
</script>

<template>
    <Head title="Lupa password" />

    <div>
        <template v-if="sent">
            <div class="grid h-14 w-14 place-items-center rounded-2xl bg-emerald-50 text-2xl text-emerald-600"><i class="pi pi-send" /></div>
            <h1 class="mt-6 text-3xl font-extrabold tracking-tight text-slate-900">Periksa email Anda</h1>
            <p class="mt-3 text-[15px] leading-relaxed text-slate-500">
                Jika alamat email terdaftar, kami telah mengirim tautan untuk mengatur ulang password. Tautan berlaku 60 menit.
            </p>
            <p class="mt-4 text-sm text-slate-400">Tidak menerima email? Periksa folder spam, atau coba lagi beberapa menit lagi.</p>
            <Link href="/login" class="mt-8 inline-flex items-center gap-2 text-sm font-semibold text-brand hover:underline"><i class="pi pi-arrow-left text-xs" /> Kembali ke halaman masuk</Link>
        </template>

        <template v-else>
            <div class="grid h-14 w-14 place-items-center rounded-2xl bg-red-50 text-2xl text-brand"><i class="pi pi-key" /></div>
            <h1 class="mt-6 text-3xl font-extrabold tracking-tight text-slate-900">Lupa password?</h1>
            <p class="mt-2 text-[15px] leading-relaxed text-slate-500">Masukkan email akun Anda. Kami akan mengirim tautan untuk membuat password baru.</p>

            <form class="mt-8 space-y-5" @submit.prevent="submit">
                <div>
                    <label for="email" class="field-label">Email</label>
                    <IconField>
                        <InputIcon class="pi pi-envelope" />
                        <InputText id="email" v-model="form.email" type="email" autocomplete="email" autofocus fluid placeholder="nama@perusahaan.com" :invalid="!!form.errors.email" />
                    </IconField>
                    <p v-if="form.errors.email" class="field-error">{{ form.errors.email }}</p>
                </div>
                <Button type="submit" label="Kirim tautan atur ulang" icon="pi pi-send" fluid size="large" :loading="form.processing" />
            </form>

            <Link href="/login" class="mt-8 inline-flex items-center gap-2 text-sm font-semibold text-slate-500 hover:text-brand"><i class="pi pi-arrow-left text-xs" /> Kembali ke halaman masuk</Link>
        </template>
    </div>
</template>
