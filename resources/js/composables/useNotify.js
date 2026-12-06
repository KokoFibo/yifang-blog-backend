import { useToast } from 'primevue/usetoast';
import { useI18n } from '@/lib/i18n';

/** Notifikasi singkat (Toast PrimeVue) yang seragam di seluruh panel. */
export function useNotify() {
    const toast = useToast();
    const { t } = useI18n();
    return {
        ok: (detail, summary = t('Success')) => toast.add({ severity: 'success', summary, detail, life: 3500 }),
        info: (detail, summary = t('Info')) => toast.add({ severity: 'info', summary, detail, life: 4500 }),
        warn: (detail, summary = t('Warning')) => toast.add({ severity: 'warn', summary, detail, life: 6000 }),
        err: (e, summary = t('Failed')) =>
            toast.add({ severity: 'error', summary, detail: e instanceof Error ? e.message : String(e), life: 6500 }),
    };
}
