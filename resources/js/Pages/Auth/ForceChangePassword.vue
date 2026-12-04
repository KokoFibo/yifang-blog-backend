<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import PasswordRules from '@/Components/PasswordRules.vue';

const form = useForm({ current_password: '', password: '', password_confirmation: '' });

function submit() {
    form.put('/password/change', { onFinish: () => form.reset('current_password', 'password', 'password_confirmation') });
}
</script>

<template>
    <Head title="Ganti password" />

    <div>
        <div class="grid h-14 w-14 place-items-center rounded-2xl bg-amber-50 text-2xl text-amber-600"><i class="pi pi-shield" /></div>
        <h1 class="mt-6 text-3xl font-extrabold tracking-tight text-slate-900">Ganti password Anda</h1>
        <p class="mt-2 text-[15px] leading-relaxed text-slate-500">
            Demi keamanan, password sementara harus diganti dengan password pribadi sebelum Anda melanjutkan.
        </p>

        <form class="mt-8 space-y-5" @submit.prevent="submit">
            <div>
                <label for="current_password" class="field-label">Password saat ini</label>
                <Password v-model="form.current_password" input-id="current_password" :feedback="false" toggle-mask fluid autocomplete="current-password" autofocus :invalid="!!form.errors.current_password" />
                <p v-if="form.errors.current_password" class="field-error">{{ form.errors.current_password }}</p>
            </div>
            <div>
                <label for="password" class="field-label">Password baru</label>
                <Password v-model="form.password" input-id="password" :feedback="false" toggle-mask fluid autocomplete="new-password" :invalid="!!form.errors.password" />
                <PasswordRules :value="form.password" />
                <p v-if="form.errors.password" class="field-error">{{ form.errors.password }}</p>
            </div>
            <div>
                <label for="password_confirmation" class="field-label">Ulangi password baru</label>
                <Password v-model="form.password_confirmation" input-id="password_confirmation" :feedback="false" toggle-mask fluid autocomplete="new-password" />
            </div>

            <Button type="submit" label="Simpan & lanjutkan" icon="pi pi-check" fluid size="large" :loading="form.processing" />
        </form>

        <button class="mt-8 text-sm font-semibold text-slate-500 hover:text-brand" @click="router.post('/logout')">
            <i class="pi pi-sign-out mr-1.5 text-xs" />Keluar
        </button>
    </div>
</template>
