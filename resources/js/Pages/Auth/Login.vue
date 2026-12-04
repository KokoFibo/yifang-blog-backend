<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({ email: '', password: '', remember: false });

function submit() {
    form.post('/login', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <Head title="Masuk" />

    <div>
        <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">Selamat datang</h1>
        <p class="mt-2 text-[15px] text-slate-500">Masuk untuk mengelola konten blog Yifang.</p>

        <form class="mt-8 space-y-5" @submit.prevent="submit">
            <div>
                <label for="email" class="field-label">Email</label>
                <IconField>
                    <InputIcon class="pi pi-envelope" />
                    <InputText id="email" v-model="form.email" type="email" autocomplete="username" autofocus fluid placeholder="nama@perusahaan.com" :invalid="!!form.errors.email" />
                </IconField>
                <p v-if="form.errors.email" class="field-error">{{ form.errors.email }}</p>
            </div>

            <div>
                <div class="mb-1.5 flex items-center justify-between">
                    <label for="password" class="text-[13px] font-semibold text-slate-700">Password</label>
                    <Link href="/forgot-password" class="text-[13px] font-semibold text-brand hover:underline" tabindex="-1">Lupa password?</Link>
                </div>
                <Password v-model="form.password" input-id="password" :feedback="false" toggle-mask fluid autocomplete="current-password" placeholder="Password Anda" :invalid="!!form.errors.password" />
                <p v-if="form.errors.password" class="field-error">{{ form.errors.password }}</p>
            </div>

            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-slate-600">
                <Checkbox v-model="form.remember" binary input-id="remember" />
                <span>Ingat saya di perangkat ini</span>
            </label>

            <Button type="submit" label="Masuk" icon="pi pi-arrow-right" icon-pos="right" fluid size="large" :loading="form.processing" />
        </form>

        <p class="mt-8 rounded-xl bg-slate-100/80 px-4 py-3 text-xs leading-relaxed text-slate-500">
            <i class="pi pi-lock mr-1.5" />Akun dibuat oleh administrator. Belum punya akun? Hubungi tim Anda.
        </p>
    </div>
</template>
