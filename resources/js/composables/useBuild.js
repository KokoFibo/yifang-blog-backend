import { computed, onBeforeUnmount, ref } from 'vue';
import { get, post } from '@/lib/http';
import { useNotify } from './useNotify';
import { useI18n } from '@/lib/i18n';

/** Status & pemicu build ulang situs statis (tombol "Terbitkan ke situs"). */
const state = ref({ enabled: false, state: 'idle', message: '' });
let timer = null;
let users = 0;

export function useBuild() {
    const notify = useNotify();
    const { t } = useI18n();
    const busy = ref(false);

    async function refresh() {
        try {
            state.value = await get('/ajax/build');
        } catch {
            /* abaikan: status hanya informatif */
        }
    }

    function poll() {
        window.clearTimeout(timer);
        timer = window.setTimeout(async () => {
            await refresh();
            if (state.value.state === 'building') poll();
        }, 4000);
    }

    async function trigger() {
        busy.value = true;
        try {
            const r = await post('/ajax/build');
            notify.ok(r.message, t('Site build'));
            await refresh();
            if (state.value.state === 'building') poll();
        } catch (e) {
            notify.err(e, t('Site build could not start'));
        } finally {
            busy.value = false;
        }
    }

    users++;
    refresh().then(() => state.value.state === 'building' && poll());
    onBeforeUnmount(() => {
        if (--users <= 0) window.clearTimeout(timer);
    });

    return {
        state,
        busy,
        building: computed(() => state.value.state === 'building'),
        refresh,
        trigger,
    };
}
