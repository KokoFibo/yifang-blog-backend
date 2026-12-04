import { watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';

/** Menampilkan notifikasi yang dikirim server lewat flash session (->with('toast', ...)). */
export function useFlashToast() {
    const page = usePage();
    const toast = useToast();

    watch(
        () => page.props.flash?.toast?.id,
        () => {
            const t = page.props.flash?.toast;
            if (!t) return;
            toast.add({
                severity: t.severity,
                summary: t.summary,
                detail: t.detail,
                life: t.severity === 'error' ? 7000 : t.severity === 'warn' ? 6000 : 3800,
            });
        },
        { immediate: true }
    );
}
