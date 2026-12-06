<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import PasswordRules from '@/Components/PasswordRules.vue';
import { fmtDateTime } from '@/lib/format';
import { useI18n } from '@/lib/i18n';

const props = defineProps({ profile: { type: Object, required: true } });
const { t } = useI18n();

const profileForm = useForm({ name: props.profile.name, email: props.profile.email });
const passForm = useForm({ current_password: '', password: '', password_confirmation: '' });

function saveProfile() {
    profileForm.put('/profile', {
        preserveScroll: true,
        onSuccess: () => profileForm.defaults({ name: profileForm.name, email: profileForm.email }),
    });
}
function savePassword() {
    passForm.put('/profile/password', {
        preserveScroll: true,
        onSuccess: () => passForm.reset(),
        onError: () => passForm.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head :title="t('My profile')" />

    <PageHeader :title="t('My profile')" :subtitle="t('Manage your account and security.')" />

    <div class="grid gap-6 lg:grid-cols-[20rem_1fr]">
        <!-- Ringkasan -->
        <aside class="card card-pad self-start text-center">
            <Avatar :label="profile.name.slice(0, 1).toUpperCase()" shape="circle" size="xlarge" class="!h-20 !w-20 !bg-brand !text-3xl !font-bold !text-white" />
            <h2 class="mt-4 text-lg font-normal text-slate-900">{{ profile.name }}</h2>
            <p class="text-sm text-slate-500">{{ profile.email }}</p>
            <Tag :value="profile.role_name" severity="secondary" class="mt-3" />
            <dl class="mt-6 space-y-2 border-t border-slate-100 pt-5 text-left text-[13px]">
                <div class="flex justify-between gap-3"><dt class="text-slate-400">{{ t('Last login') }}</dt><dd class="text-right text-slate-700">{{ fmtDateTime(profile.last_login_at) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">{{ t('Account created') }}</dt><dd class="text-right text-slate-700">{{ fmtDateTime(profile.created_at) }}</dd></div>
            </dl>
        </aside>

        <div class="space-y-6">
            <section class="card card-pad">
                <h2 class="mb-1 text-base font-bold text-slate-900">{{ t('Account details') }}</h2>
                <p class="mb-5 text-sm text-slate-500">{{ t('The name shown on articles and activity logs.') }}</p>
                <form class="space-y-4" @submit.prevent="saveProfile">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="field-label">{{ t('Full name') }}</label>
                            <InputText v-model="profileForm.name" fluid :invalid="!!profileForm.errors.name" />
                            <p v-if="profileForm.errors.name" class="field-error">{{ profileForm.errors.name }}</p>
                        </div>
                        <div>
                            <label class="field-label">Email</label>
                            <InputText v-model="profileForm.email" type="email" fluid :invalid="!!profileForm.errors.email" />
                            <p v-if="profileForm.errors.email" class="field-error">{{ profileForm.errors.email }}</p>
                        </div>
                    </div>
                    <div class="flex justify-end"><Button type="submit" :label="t('Save profile')" icon="pi pi-check" :loading="profileForm.processing" :disabled="!profileForm.isDirty" /></div>
                </form>
            </section>

            <section class="card card-pad">
                <h2 class="mb-1 text-base font-bold text-slate-900">{{ t('Change password') }}</h2>
                <p class="mb-5 text-sm text-slate-500">{{ t('After changing it, sessions on other devices will be signed out.') }}</p>
                <form class="space-y-4" @submit.prevent="savePassword">
                    <div>
                        <label class="field-label">{{ t('Current password') }}</label>
                        <Password v-model="passForm.current_password" :feedback="false" toggle-mask fluid autocomplete="current-password" :invalid="!!passForm.errors.current_password" />
                        <p v-if="passForm.errors.current_password" class="field-error">{{ passForm.errors.current_password }}</p>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="field-label">{{ t('New password') }}</label>
                            <Password v-model="passForm.password" :feedback="false" toggle-mask fluid autocomplete="new-password" :invalid="!!passForm.errors.password" />
                            <PasswordRules :value="passForm.password" />
                            <p v-if="passForm.errors.password" class="field-error">{{ passForm.errors.password }}</p>
                        </div>
                        <div>
                            <label class="field-label">{{ t('Repeat new password') }}</label>
                            <Password v-model="passForm.password_confirmation" :feedback="false" toggle-mask fluid autocomplete="new-password" />
                        </div>
                    </div>
                    <div class="flex justify-end"><Button type="submit" :label="t('Change password')" icon="pi pi-key" :loading="passForm.processing" :disabled="!passForm.current_password || !passForm.password" /></div>
                </form>
            </section>
        </div>
    </div>
</template>
