<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import PasswordRules from '@/Components/PasswordRules.vue';
import { useI18n } from '@/lib/i18n';

const props = defineProps({
    token: { type: String, required: true },
    email: { type: String, default: '' },
});

const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
const { t } = useI18n();

function submit() {
    form.post('/reset-password', { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <Head :title="t('Reset password')" />

    <div>
        <div class="grid h-14 w-14 place-items-center rounded-2xl bg-red-50 text-2xl text-brand"><i class="pi pi-lock" /></div>
        <h1 class="mt-6 text-3xl font-normal tracking-tight text-slate-900">{{ t('Create a new password') }}</h1>
        <p class="mt-2 text-[15px] text-slate-500">{{ t('For account {email}', { email }) }}</p>

        <form class="mt-8 space-y-5" @submit.prevent="submit">
            <div>
                <label for="password" class="field-label">{{ t('New password') }}</label>
                <Password v-model="form.password" input-id="password" :feedback="false" toggle-mask fluid autocomplete="new-password" autofocus :invalid="!!form.errors.password" />
                <PasswordRules :value="form.password" />
                <p v-if="form.errors.password" class="field-error">{{ form.errors.password }}</p>
            </div>
            <div>
                <label for="password_confirmation" class="field-label">{{ t('Repeat new password') }}</label>
                <Password v-model="form.password_confirmation" input-id="password_confirmation" :feedback="false" toggle-mask fluid autocomplete="new-password" />
            </div>

            <Message v-if="form.errors.email" severity="error" :closable="false" size="small">{{ form.errors.email }}</Message>

            <Button type="submit" :label="t('Save new password')" icon="pi pi-check" fluid size="large" :loading="form.processing" />
        </form>

        <Link href="/forgot-password" class="mt-8 inline-flex items-center gap-2 text-sm font-semibold text-slate-500 hover:text-brand">{{ t('Request a new link') }}</Link>
    </div>
</template>
