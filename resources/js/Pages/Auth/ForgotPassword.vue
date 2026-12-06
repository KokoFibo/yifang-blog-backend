<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useI18n } from '@/lib/i18n';

defineProps({ sent: { type: Boolean, default: false } });

const form = useForm({ email: '' });
const { t } = useI18n();

function submit() {
    form.post('/forgot-password', { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('Forgot password?')" />

    <div>
        <template v-if="sent">
            <div class="grid h-14 w-14 place-items-center rounded-2xl bg-emerald-50 text-2xl text-emerald-600"><i class="pi pi-send" /></div>
            <h1 class="mt-6 text-3xl font-normal tracking-tight text-slate-900">{{ t('Check your email') }}</h1>
            <p class="mt-3 text-[15px] leading-relaxed text-slate-500">
                {{ t('If the email is registered, we sent a password reset link valid for 60 minutes.') }}
            </p>
            <p class="mt-4 text-sm text-slate-400">{{ t('Didn’t receive it? Check spam or try again in a few minutes.') }}</p>
            <Link href="/login" class="mt-8 inline-flex items-center gap-2 text-sm font-semibold text-brand hover:underline"><i class="pi pi-arrow-left text-xs" /> {{ t('Back to sign in') }}</Link>
        </template>

        <template v-else>
            <div class="grid h-14 w-14 place-items-center rounded-2xl bg-red-50 text-2xl text-brand"><i class="pi pi-key" /></div>
            <h1 class="mt-6 text-3xl font-normal tracking-tight text-slate-900">{{ t('Forgot password?') }}</h1>
            <p class="mt-2 text-[15px] leading-relaxed text-slate-500">{{ t('Enter your account email to receive a reset link.') }}</p>

            <form class="mt-8 space-y-5" @submit.prevent="submit">
                <div>
                    <label for="email" class="field-label">Email</label>
                    <IconField>
                        <InputIcon class="pi pi-envelope" />
                        <InputText id="email" v-model="form.email" type="email" autocomplete="email" autofocus fluid placeholder="name@company.com" :invalid="!!form.errors.email" />
                    </IconField>
                    <p v-if="form.errors.email" class="field-error">{{ form.errors.email }}</p>
                </div>
                <Button type="submit" :label="t('Send reset link')" icon="pi pi-send" fluid size="large" :loading="form.processing" />
            </form>

            <Link href="/login" class="mt-8 inline-flex items-center gap-2 text-sm font-semibold text-slate-500 hover:text-brand"><i class="pi pi-arrow-left text-xs" /> {{ t('Back to sign in') }}</Link>
        </template>
    </div>
</template>
