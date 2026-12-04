<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import PageHeader from '@/Components/PageHeader.vue';

const props = defineProps({
    roles: { type: Array, required: true },
    permissions: { type: Array, required: true },
});

const confirm = useConfirm();
const selectedId = ref(props.roles[0]?.id ?? null);
const creating = ref(false);

const selected = computed(() => props.roles.find((r) => r.id === selectedId.value) ?? null);
const groups = computed(() => {
    const map = new Map();
    for (const p of props.permissions) {
        if (!map.has(p.group)) map.set(p.group, []);
        map.get(p.group).push(p);
    }
    return [...map.entries()].map(([name, items]) => ({ name, items }));
});

const form = useForm({ name: '', description: '', permissions: [] });
const locked = computed(() => !creating.value && selected.value?.locked);

function load() {
    form.defaults(
        creating.value
            ? { name: '', description: '', permissions: [] }
            : { name: selected.value?.name ?? '', description: selected.value?.description ?? '', permissions: [...(selected.value?.permissions ?? [])] }
    );
    form.reset();
    form.clearErrors();
}
watch([selectedId, creating], load, { immediate: true });
// setelah simpan, data peran diperbarui dari server
watch(() => props.roles, load);

function pick(r) {
    creating.value = false;
    selectedId.value = r.id;
}
function startCreate() {
    creating.value = true;
}
function toggle(key, checked) {
    form.permissions = checked ? [...new Set([...form.permissions, key])] : form.permissions.filter((k) => k !== key);
}
function toggleGroup(items, checked) {
    const keys = items.map((i) => i.key);
    form.permissions = checked ? [...new Set([...form.permissions, ...keys])] : form.permissions.filter((k) => !keys.includes(k));
}
const groupState = (items) => items.every((i) => form.permissions.includes(i.key));

function save() {
    if (creating.value) {
        form.post('/roles', { preserveScroll: true, onSuccess: () => (creating.value = false) });
    } else {
        form.put(`/roles/${selected.value.id}`, { preserveScroll: true });
    }
}
function remove() {
    const r = selected.value;
    confirm.require({
        header: 'Hapus peran?',
        message: `Peran "${r.name}" akan dihapus.`,
        icon: 'pi pi-trash',
        rejectProps: { label: 'Batal', severity: 'secondary', outlined: true },
        acceptProps: { label: 'Hapus', severity: 'danger' },
        accept: () => {
            router.delete(`/roles/${r.id}`, { preserveScroll: true, onSuccess: () => (selectedId.value = props.roles[0]?.id ?? null) });
        },
    });
}
</script>

<template>
    <Head title="Peran & Izin" />

    <PageHeader title="Peran & Izin" subtitle="Atur apa yang boleh dilakukan setiap peran.">
        <Button label="Peran baru" icon="pi pi-plus" @click="startCreate" />
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-[18rem_1fr]">
        <!-- Daftar peran -->
        <div class="card overflow-hidden self-start">
            <button
                v-for="r in roles"
                :key="r.id"
                class="flex w-full items-center gap-3 border-b border-slate-100 px-4 py-3.5 text-left transition last:border-0"
                :class="!creating && selectedId === r.id ? 'bg-red-50' : 'hover:bg-slate-50'"
                @click="pick(r)"
            >
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg text-sm" :class="r.locked ? 'bg-slate-800 text-white' : 'bg-slate-100 text-slate-500'">
                    <i class="pi" :class="r.locked ? 'pi-lock' : 'pi-shield'" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-[14px] font-bold" :class="!creating && selectedId === r.id ? 'text-brand' : 'text-slate-800'">{{ r.name }}</span>
                    <span class="block text-xs text-slate-400">{{ r.users_count }} pengguna{{ r.is_system ? ' · bawaan' : '' }}</span>
                </span>
            </button>
        </div>

        <!-- Editor peran -->
        <div class="card card-pad">
            <form v-if="creating || selected" @submit.prevent="save">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="field-label">Nama peran</label>
                        <InputText v-model="form.name" fluid :disabled="locked || (!creating && selected.is_system)" maxlength="80" :invalid="!!form.errors.name" />
                        <p v-if="form.errors.name" class="field-error">{{ form.errors.name }}</p>
                    </div>
                    <div>
                        <label class="field-label">Deskripsi</label>
                        <InputText v-model="form.description" fluid :disabled="locked" maxlength="250" />
                    </div>
                </div>

                <Message v-if="locked" severity="info" :closable="false" class="mt-5" size="small">
                    Peran ini selalu memiliki semua izin dan tidak bisa diubah.
                </Message>

                <div class="mt-6 space-y-6">
                    <div v-for="g in groups" :key="g.name">
                        <div class="mb-2 flex items-center justify-between">
                            <p class="section-title">{{ g.name }}</p>
                            <button v-if="!locked" type="button" class="text-xs font-semibold text-brand hover:underline" @click="toggleGroup(g.items, !groupState(g.items))">
                                {{ groupState(g.items) ? 'Kosongkan' : 'Pilih semua' }}
                            </button>
                        </div>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <label
                                v-for="p in g.items"
                                :key="p.key"
                                class="flex items-start gap-3 rounded-xl border px-3.5 py-3 text-sm transition"
                                :class="[form.permissions.includes(p.key) ? 'border-red-200 bg-red-50/50' : 'border-slate-200', locked ? 'cursor-default' : 'cursor-pointer hover:border-slate-300']"
                            >
                                <Checkbox :model-value="form.permissions.includes(p.key)" binary :disabled="locked" class="mt-0.5" @update:model-value="(v) => toggle(p.key, v)" />
                                <span class="leading-snug text-slate-700">{{ p.label }}</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div v-if="!locked" class="mt-8 flex items-center justify-between border-t border-slate-100 pt-5">
                    <Button v-if="!creating && !selected.is_system" type="button" label="Hapus peran" icon="pi pi-trash" severity="danger" text @click="remove" />
                    <span v-else />
                    <div class="flex gap-2">
                        <Button v-if="creating" type="button" label="Batal" severity="secondary" outlined @click="creating = false" />
                        <Button type="submit" :label="creating ? 'Buat peran' : 'Simpan perubahan'" icon="pi pi-check" :loading="form.processing" :disabled="!creating && !form.isDirty" />
                    </div>
                </div>
            </form>
            <p v-else class="py-10 text-center text-slate-400">Pilih peran di sebelah kiri.</p>
        </div>
    </div>
</template>
