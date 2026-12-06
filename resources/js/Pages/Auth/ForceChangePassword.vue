<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import PasswordRules from '@/Components/PasswordRules.vue';
import { useI18n } from '@/lib/i18n';

const form = useForm({ current_password: '', password: '', password_confirmation: '' });
const { t } = useI18n();

function submit() {
    form.put('/password/change', { onFinish: () => form.reset('current_password', 'password', 'password_confirmation') });
}
</script>

<template>
    <Head :title="t('Change password')" />

    <div>
        <div class="grid h-14 w-14 place-items-center rounded-2xl bg-amber-50 text-2xl text-amber-600"><i class="pi pi-shield" /></div>
        <h1 class="mt-6 text-3xl font-normal tracking-tight text-slate-900">{{ t('Change your password') }}</h1>
        <p class="mt-2 text-[15px] leading-relaxed text-slate-500">
            {{ t('For security, replace the temporary password before continuing.') }}
        </p>

        <form class="mt-8 space-y-5" @submit.prevent="submit">
            <div>
                <label for="current_password" class="field-label">{{ t('Current password') }}</label>
                <Password v-model="form.current_password" input-id="current_password" :feedback="false" toggle-mask fluid autocomplete="current-password" autofocus :invalid="!!form.errors.current_password" />
                <p v-if="form.errors.current_password" class="field-error">{{ form.errors.current_password }}</p>
            </div>
            <div>
                <label for="password" class="field-label">{{ t('New password') }}</label>
                <Password v-model="form.password" input-id="password" :feedback="false" toggle-mask fluid autocomplete="new-password" :invalid="!!form.errors.password" />
                <PasswordRules :value="form.password" />
                <p v-if="form.errors.password" class="field-error">{{ form.errors.password }}</p>
            </div>
            <div>
                <label for="password_confirmation" class="field-label">{{ t('Repeat new password') }}</label>
                <Password v-model="form.password_confirmation" input-id="password_confirmation" :feedback="false" toggle-mask fluid autocomplete="new-password" />
            </div>

            <Button type="submit" :label="t('Save and continue')" icon="pi pi-check" fluid size="large" :loading="form.processing" />
        </form>

        <button class="mt-8 text-sm font-semibold text-slate-500 hover:text-brand" @click="router.post('/logout')">
            <i class="pi pi-sign-out mr-1.5 text-xs" />{{ t('Logout') }}
        </button>
    </div>
</template>
