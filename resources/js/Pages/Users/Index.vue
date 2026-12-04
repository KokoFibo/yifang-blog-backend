<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import PageHeader from '@/Components/PageHeader.vue';
import PasswordRules from '@/Components/PasswordRules.vue';
import { timeAgo } from '@/lib/format';

const props = defineProps({
    users: { type: Array, required: true },
    roles: { type: Array, required: true },
});

const confirm = useConfirm();
const filter = ref('');
const roleOptions = computed(() => props.roles.map((r) => ({ label: r.name, value: r.id })));

const roleTone = { developer: 'contrast', superadmin: 'danger', admin: 'warn', editor: 'info', author: 'secondary' };

// ---- Tambah / ubah ----
const dialog = reactive({ open: false, user: null });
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
        header: 'Hapus pengguna?',
        message: `Akun ${u.name} (${u.email}) akan dihapus permanen. Artikel yang pernah ia tulis tetap ada.`,
        icon: 'pi pi-trash',
        rejectProps: { label: 'Batal', severity: 'secondary', outlined: true },
        acceptProps: { label: 'Hapus', severity: 'danger' },
        accept: () => router.delete(`/users/${u.id}`, { preserveScroll: true }),
    });
}
</script>

<template>
    <Head title="Pengguna" />

    <PageHeader title="Pengguna" subtitle="Akun hanya bisa dibuat di sini. Tidak ada pendaftaran mandiri.">
        <Button label="Tambah pengguna" icon="pi pi-user-plus" @click="openNew" />
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="border-b border-slate-100 p-4">
            <IconField class="w-full sm:w-72"><InputIcon class="pi pi-search" /><InputText v-model="filter" placeholder="Cari nama atau email…" fluid /></IconField>
        </div>
        <DataTable :value="users" :filters="{ global: { value: filter, matchMode: 'contains' } }" :global-filter-fields="['name', 'email', 'role_name']" paginator :rows="15" data-key="id" row-hover class="p-datatable-lg">
            <template #empty><p class="py-12 text-center text-slate-400">Tidak ada pengguna.</p></template>

            <Column field="name" header="Pengguna" sortable style="min-width: 17rem">
                <template #body="{ data }">
                    <div class="flex items-center gap-3">
                        <Avatar :label="data.name.slice(0, 1).toUpperCase()" shape="circle" class="!bg-slate-100 !font-bold !text-slate-600" />
                        <div class="min-w-0">
                            <p class="truncate text-[14px] font-bold text-slate-800">{{ data.name }} <span v-if="data.is_self" class="ml-1 text-xs font-semibold text-brand">(Anda)</span></p>
                            <p class="truncate text-xs text-slate-400">{{ data.email }}</p>
                        </div>
                    </div>
                </template>
            </Column>
            <Column field="role_name" header="Peran" sortable style="width: 10rem">
                <template #body="{ data }"><Tag :value="data.role_name" :severity="roleTone[data.role_slug] ?? 'secondary'" /></template>
            </Column>
            <Column header="Status" style="width: 11rem">
                <template #body="{ data }">
                    <div class="flex flex-wrap gap-1">
                        <Tag :value="data.is_active ? 'Aktif' : 'Nonaktif'" :severity="data.is_active ? 'success' : 'secondary'" rounded />
                        <Tag v-if="data.must_change_password" value="Wajib ganti password" severity="warn" rounded v-tooltip.top="'Harus mengganti password saat login berikutnya'" />
                    </div>
                </template>
            </Column>
            <Column field="last_login_at" header="Login terakhir" sortable style="width: 10rem">
                <template #body="{ data }"><span class="text-[13px] text-slate-500">{{ data.last_login_at ? timeAgo(data.last_login_at) : 'Belum pernah' }}</span></template>
            </Column>
            <Column header="" style="width: 9.5rem">
                <template #body="{ data }">
                    <div v-if="data.locked" class="text-right text-xs text-slate-400"><i class="pi pi-lock mr-1" />Dikunci</div>
                    <div v-else class="flex justify-end gap-0.5">
                        <Button icon="pi pi-pencil" text rounded severity="secondary" size="small" v-tooltip.top="'Ubah'" @click="openEdit(data)" />
                        <Button icon="pi pi-key" text rounded severity="secondary" size="small" v-tooltip.top="'Atur password sementara'" @click="openPassword(data)" />
                        <Button v-if="!data.is_self" icon="pi pi-trash" text rounded severity="danger" size="small" v-tooltip.top="'Hapus'" @click="remove(data)" />
                    </div>
                </template>
            </Column>
        </DataTable>
    </div>

    <!-- Tambah / ubah -->
    <Dialog v-model:visible="dialog.open" modal :header="dialog.user ? 'Ubah pengguna' : 'Tambah pengguna'" :style="{ width: '30rem', maxWidth: '96vw' }">
        <form class="space-y-4" @submit.prevent="save">
            <div>
                <label class="field-label">Nama lengkap</label>
                <InputText v-model="form.name" fluid autofocus :invalid="!!form.errors.name" />
                <p v-if="form.errors.name" class="field-error">{{ form.errors.name }}</p>
            </div>
            <div>
                <label class="field-label">Email</label>
                <InputText v-model="form.email" type="email" fluid :invalid="!!form.errors.email" />
                <p v-if="form.errors.email" class="field-error">{{ form.errors.email }}</p>
            </div>
            <div>
                <label class="field-label">Peran</label>
                <Select v-model="form.role_id" :options="roleOptions" option-label="label" option-value="value" fluid :disabled="dialog.user?.is_self" :invalid="!!form.errors.role_id" />
                <p v-if="form.errors.role_id" class="field-error">{{ form.errors.role_id }}</p>
                <p v-else-if="form.role_id" class="hint">{{ roles.find((r) => r.id === form.role_id)?.description }}</p>
            </div>

            <template v-if="!dialog.user">
                <div>
                    <div class="mb-1.5 flex items-center justify-between">
                        <label class="text-[13px] font-semibold text-slate-700">Password sementara</label>
                        <button type="button" class="text-xs font-semibold text-brand hover:underline" @click="generatePassword">Buat otomatis</button>
                    </div>
                    <InputText v-model="form.password" fluid autocomplete="off" :invalid="!!form.errors.password" />
                    <PasswordRules :value="form.password" />
                    <p v-if="form.errors.password" class="field-error">{{ form.errors.password }}</p>
                </div>
                <label class="flex cursor-pointer items-center gap-2.5 text-sm text-slate-600">
                    <Checkbox v-model="form.must_change_password" binary />
                    Wajib ganti password saat login pertama
                </label>
                <p class="hint">Sampaikan password sementara ini kepada pengguna lewat saluran yang aman.</p>
            </template>

            <label v-else class="flex cursor-pointer items-center justify-between rounded-xl bg-slate-50 px-4 py-3 text-sm">
                <span><span class="font-semibold text-slate-700">Akun aktif</span><span class="block text-xs text-slate-400">Akun nonaktif tidak bisa masuk.</span></span>
                <ToggleSwitch v-model="form.is_active" :disabled="dialog.user.is_self" />
            </label>
            <p v-if="form.errors.is_active" class="field-error">{{ form.errors.is_active }}</p>

            <div class="flex justify-end gap-2 pt-2">
                <Button type="button" label="Batal" severity="secondary" outlined @click="dialog.open = false" />
                <Button type="submit" :label="dialog.user ? 'Simpan' : 'Buat akun'" icon="pi pi-check" :loading="form.processing" />
            </div>
        </form>
    </Dialog>

    <!-- Atur password -->
    <Dialog v-model:visible="pw.open" modal header="Atur password sementara" :style="{ width: '28rem', maxWidth: '96vw' }">
        <form v-if="pw.user" class="space-y-4" @submit.prevent="savePassword">
            <p class="text-sm text-slate-500">Untuk <strong class="text-slate-700">{{ pw.user.name }}</strong>. Semua sesinya akan keluar dan ia wajib menggantinya saat login berikutnya.</p>
            <div>
                <div class="mb-1.5 flex items-center justify-between">
                    <label class="text-[13px] font-semibold text-slate-700">Password sementara</label>
                    <button type="button" class="text-xs font-semibold text-brand hover:underline" @click="generateTemp">Buat otomatis</button>
                </div>
                <InputText v-model="pwForm.password" fluid autocomplete="off" autofocus :invalid="!!pwForm.errors.password" />
                <PasswordRules :value="pwForm.password" />
                <p v-if="pwForm.errors.password" class="field-error">{{ pwForm.errors.password }}</p>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <Button type="button" label="Batal" severity="secondary" outlined @click="pw.open = false" />
                <Button type="submit" label="Simpan" icon="pi pi-check" :loading="pwForm.processing" />
            </div>
        </form>
    </Dialog>
</template>
