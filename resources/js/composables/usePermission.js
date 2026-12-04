import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

/** can('posts.create') atau canAny(['media.upload', 'media.manage']) berdasarkan izin peran pengguna. */
export function usePermission() {
    const page = usePage();
    const permissions = computed(() => page.props.auth?.user?.permissions ?? []);
    return {
        permissions,
        can: (key) => permissions.value.includes(key),
        canAny: (keys) => keys.some((k) => permissions.value.includes(k)),
    };
}
