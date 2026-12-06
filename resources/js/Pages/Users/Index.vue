<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import PageHeader from '@/Components/PageHeader.vue';
import PasswordRules from '@/Components/PasswordRules.vue';
import { timeAgo } from '@/lib/format';
import { useI18n } from '@/lib/i18n';

const props = defineProps({
    users: { type: Array, required: true },
    roles: { type: Array, required: true },
});

const page = usePage();
const confirm = useConfirm();
const { t } = useI18n();
const filter = ref('');
const perPage = ref(10);
const first = ref(0);
const roleOptions = computed(() => props.roles.map((r) => ({ label: r.name, value: r.id })));
const actorRole = computed(() => page.props.auth.user.role_name);

const roleTone = { developer: 'contrast', superadmin: 'danger', admin: 'warn', editor: 'info', author: 'secondary' };
watch(filter, () => (first.value = 0));

// ---- Tambah / ubah ----
const dialog = reactive({ open: false, user: null });
const dialogRoleOptions = computed(() => {
    if (!dialog.user?.is_self || roleOptions.value.some((r) => r.value === dialog.user.role_id)) return roleOptions.value;
    return [...roleOptions.value, { label: dialog.user.role_name, value: dialog.user.role_id }];
});
const form = useForm({ name: '', email: '', role_id: null, password: '', is_active: true, must_change_password: true });

function generatePassword() {
    const chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    const buf = new Uint32Array(14);
    crypto.getRandomValues(buf);
    let pw = Array.from(buf, (n) => chars[n % chars.length]).join('');
    // pastikan ada huruf dan angka
    pw = pw.slice(0, 12) + 'a7';
    form.password = pw;
}
function openNew() {
    dialog.user = null;
    form.defaults({ name: '', email: '', role_id: props.roles.find((r) => r.slug === 'author')?.id ?? props.roles[0]?.id ?? null, password: '', is_active: true, must_change_password: true });
    form.reset();
    form.clearErrors();
    dialog.open = true;
}
function openEdit(u) {
    dialog.user = u;
    form.defaults({ name: u.name, email: u.email, role_id: u.role_id, password: '', is_active: u.is_active, must_change_password: false });
    form.reset();
    form.clearErrors();
    dialog.open = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (dialog.open = false) };
    if (dialog.user) form.put(`/users/${dialog.user.id}`, opts);
    else form.post('/users', opts);
}

// ---- Atur password ----
const pw = reactive({ open: false, user: null });
const pwForm = useForm({ password: '' });
function openPassword(u) {
    pw.user = u;
    pwForm.reset();
    pwForm.clearErrors();
    pw.open = true;
}
function savePassword() {
    pwForm.put(`/users/${pw.user.id}/password`, { preserveScroll: true, onSuccess: () => (pw.open = false) });
}
function generateTemp() {
    const chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    const buf = new Uint32Array(12);
    crypto.getRandomValues(buf);
    pwForm.password = Array.from(buf, (n) => chars[n % chars.length]).join('') + 'a7';
}

function remove(u) {
    confirm.require({
        header: t('Delete user?'),
        message: t('Account {name} ({email}) will be permanently deleted. Their articles remain.', { name: u.name, email: u.email }),
        icon: 'pi pi-trash',
        rejectProps: { label: t('Cancel'), severity: 'secondary', outlined: true },
        acceptProps: { label: t('Delete'), severity: 'danger' },
        accept: () => router.delete(`/users/${u.id}`, { preserveScroll: true }),
    });
}
function setPerPage(rows) {
    perPage.value = rows;
    first.value = 0;
}
function onPage(event) {
    first.value = event.first;
}
</script>

<template>
    <Head :title="t('Users')" />

    <PageHeader :title="t('Users')" :subtitle="t('Hierarchy: Developer > Super Admin > Admin > Editor > Author.')">
        <Button :label="t('Add user')" icon="pi pi-user-plus" @click="openNew" />
    </PageHeader>

    <div class="card overflow-hidden">
        <Message severity="info" :closable="false" class="m-4">
            {{ t('You are signed in as {role}. You can add and manage: {roles}. Developers can manage every level; other roles can only manage lower levels.', { role: actorRole, roles: roleOptions.map((r) => r.label).join(', ') || t('own profile') }) }}
        </Message>
        <div class="flex flex-wrap items-center gap-3 border-y border-slate-100 p-4">
            <IconField class="w-full sm:w-72"><InputIcon class="pi pi-search" /><InputText v-model="filter" :placeholder="t('Search name or email…')" fluid /></IconField>
            <div class="flex items-center gap-2 sm:ml-auto">
                <span class="text-xs text-slate-400">{{ t('Per page') }}</span>
                <Select :model-value="perPage" :options="[5, 10]" class="w-24" @update:model-value="setPerPage" />
            </div>
        </div>
        <DataTable
            :value="users"
            :filters="{ global: { value: filter, matchMode: 'contains' } }"
            :global-filter-fields="['name', 'email', 'role_name']"
            paginator
            :rows="perPage"
            :first="first"
            :rows-per-page-options="[5, 10]"
            paginator-template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink"
            data-key="id"
            row-hover
            scrollable
            table-style="min-width: 56rem"
            class="p-datatable-lg"
            @page="onPage"
        >
            <template #empty><p class="py-12 text-center text-slate-400">{{ t('No users yet.') }}</p></template>

            <Column field="name" :header="t('Users')" sortable style="min-width: 17rem">
                <template #body="{ data }">
                    <div class="flex items-center gap-3">
                        <Avatar :label="data.name.slice(0, 1).toUpperCase()" shape="circle" class="!bg-slate-100 !font-bold !text-slate-600" />
                        <div class="min-w-0">
                            <p class="truncate text-[14px] font-bold text-slate-800">{{ data.name }} <span v-if="data.is_self" class="ml-1 text-xs font-semibold text-brand">({{ t('You') }})</span></p>
                            <p class="truncate text-xs text-slate-400">{{ data.email }}</p>
                        </div>
                    </div>
                </template>
            </Column>
            <Column field="role_name" :header="t('Roles')" sortable style="width: 10rem">
                <template #body="{ data }"><Tag :value="data.role_name" :severity="roleTone[data.role_slug] ?? 'secondary'" /></template>
            </Column>
            <Column :header="t('Status')" style="width: 11rem">
                <template #body="{ data }">
                    <div class="flex flex-wrap gap-1">
                        <Tag :value="data.is_active ? t('Active') : t('Inactive')" :severity="data.is_active ? 'success' : 'secondary'" rounded />
                        <Tag v-if="data.must_change_password" :value="t('Password change required')" severity="warn" rounded v-tooltip.top="t('Must change password at next sign in')" />
                    </div>
                </template>
            </Column>
            <Column field="last_login_at" :header="t('Last login')" sortable style="width: 10rem">
                <template #body="{ data }"><span class="text-[13px] text-slate-500">{{ data.last_login_at ? timeAgo(data.last_login_at) : t('Never') }}</span></template>
            </Column>
            <Column header="" style="width: 9.5rem">
                <template #body="{ data }">
                    <div v-if="data.locked" class="text-right text-xs text-slate-400"><i class="pi pi-lock mr-1" />{{ t('Locked') }}</div>
                    <div v-else class="flex justify-end gap-0.5">
                        <Button icon="pi pi-pencil" text rounded severity="secondary" size="small" v-tooltip.top="t('Edit')" @click="openEdit(data)" />
                        <Button icon="pi pi-key" text rounded severity="secondary" size="small" v-tooltip.top="t('Set temporary password')" @click="openPassword(data)" />
                        <Button v-if="!data.is_self" icon="pi pi-trash" text rounded severity="danger" size="small" v-tooltip.top="t('Delete')" @click="remove(data)" />
                    </div>
                </template>
            </Column>
        </DataTable>
    </div>

    <!-- Tambah / ubah -->
    <Dialog v-model:visible="dialog.open" modal :header="dialog.user ? t('Edit user') : t('Add user')" :style="{ width: '30rem', maxWidth: '96vw' }">
        <form class="space-y-4" @submit.prevent="save">
            <div>
                <label class="field-label">{{ t('Full name') }}</label>
                <InputText v-model="form.name" fluid autofocus :invalid="!!form.errors.name" />
                <p v-if="form.errors.name" class="field-error">{{ form.errors.name }}</p>
            </div>
            <div>
                <label class="field-label">Email</label>
                <InputText v-model="form.email" type="email" fluid :invalid="!!form.errors.email" />
                <p v-if="form.errors.email" class="field-error">{{ form.errors.email }}</p>
            </div>
            <div>
                <label class="field-label">{{ t('Roles') }}</label>
                <Select v-model="form.role_id" :options="dialogRoleOptions" option-label="label" option-value="value" fluid :disabled="dialog.user?.is_self" :invalid="!!form.errors.role_id" />
                <p v-if="form.errors.role_id" class="field-error">{{ form.errors.role_id }}</p>
                <p v-else-if="form.role_id" class="hint">{{ roles.find((r) => r.id === form.role_id)?.description }}</p>
            </div>

            <template v-if="!dialog.user">
                <div>
                    <div class="mb-1.5 flex items-center justify-between">
                        <label class="text-[13px] font-semibold text-slate-700">{{ t('Temporary password') }}</label>
                        <button type="button" class="text-xs font-semibold text-brand hover:underline" @click="generatePassword">{{ t('Generate') }}</button>
                    </div>
                    <InputText v-model="form.password" fluid autocomplete="off" :invalid="!!form.errors.password" />
                    <PasswordRules :value="form.password" />
                    <p v-if="form.errors.password" class="field-error">{{ form.errors.password }}</p>
                </div>
                <label class="flex cursor-pointer items-center gap-2.5 text-sm text-slate-600">
                    <Checkbox v-model="form.must_change_password" binary />
                    {{ t('Require password change on first login') }}
                </label>
                <p class="hint">{{ t('Share this temporary password through a secure channel.') }}</p>
            </template>

            <label v-else class="flex cursor-pointer items-center justify-between rounded-xl bg-slate-50 px-4 py-3 text-sm">
                <span><span class="font-semibold text-slate-700">{{ t('Account active') }}</span><span class="block text-xs text-slate-400">{{ t('Inactive accounts cannot sign in.') }}</span></span>
                <ToggleSwitch v-model="form.is_active" :disabled="dialog.user.is_self" />
            </label>
            <p v-if="form.errors.is_active" class="field-error">{{ form.errors.is_active }}</p>

            <div class="flex justify-end gap-2 pt-2">
                <Button type="button" :label="t('Cancel')" severity="secondary" outlined @click="dialog.open = false" />
                <Button type="submit" :label="dialog.user ? t('Save') : t('Create account')" icon="pi pi-check" :loading="form.processing" />
            </div>
        </form>
    </Dialog>

    <!-- Atur password -->
    <Dialog v-model:visible="pw.open" modal :header="t('Set temporary password')" :style="{ width: '28rem', maxWidth: '96vw' }">
        <form v-if="pw.user" class="space-y-4" @submit.prevent="savePassword">
            <p class="text-sm text-slate-500">{{ t('For {name}. All sessions will be signed out and this password must be changed at next sign in.', { name: pw.user.name }) }}</p>
            <div>
                <div class="mb-1.5 flex items-center justify-between">
                    <label class="text-[13px] font-semibold text-slate-700">{{ t('Temporary password') }}</label>
                    <button type="button" class="text-xs font-semibold text-brand hover:underline" @click="generateTemp">{{ t('Generate') }}</button>
                </div>
                <InputText v-model="pwForm.password" fluid autocomplete="off" autofocus :invalid="!!pwForm.errors.password" />
                <PasswordRules :value="pwForm.password" />
                <p v-if="pwForm.errors.password" class="field-error">{{ pwForm.errors.password }}</p>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <Button type="button" :label="t('Cancel')" severity="secondary" outlined @click="pw.open = false" />
                <Button type="submit" :label="t('Save')" icon="pi pi-check" :loading="pwForm.processing" />
            </div>
        </form>
    </Dialog>
</template>
