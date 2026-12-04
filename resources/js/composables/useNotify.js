import { useToast } from 'primevue/usetoast';

/** Notifikasi singkat (Toast PrimeVue) yang seragam di seluruh panel. */
export function useNotify() {
    const toast = useToast();
    return {
        ok: (detail, summary = 'Berhasil') => toast.add({ severity: 'success', summary, detail, life: 3500 }),
        info: (detail, summary = 'Info') => toast.add({ severity: 'info', summary, detail, life: 4500 }),
        warn: (detail, summary = 'Perhatian') => toast.add({ severity: 'warn', summary, detail, life: 6000 }),
        err: (e, summary = 'Gagal') =>
            toast.add({ severity: 'error', summary, detail: e instanceof Error ? e.message : String(e), life: 6500 }),
    };
}
