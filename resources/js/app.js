import '../css/app.css';
import '@fontsource-variable/plus-jakarta-sans';
import 'primeicons/primeicons.css';

import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import PrimeVue from 'primevue/config';
import ToastService from 'primevue/toastservice';
import ConfirmationService from 'primevue/confirmationservice';
import Tooltip from 'primevue/tooltip';

import { preset } from './theme';
import { primeComponents } from './primevue-components';
import AppLayout from './Layouts/AppLayout.vue';
import GuestLayout from './Layouts/GuestLayout.vue';

createInertiaApp({
    title: (title) => (title ? `${title} · Yifang CMS` : 'Yifang CMS'),

    resolve: (name) =>
        resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')).then((module) => {
            // Layout persisten: halaman Auth/* & Error memakai layout tamu, lainnya layout panel
            module.default.layout ??= name.startsWith('Auth/') || name === 'Error' ? GuestLayout : AppLayout;
            return module;
        }),

    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) });

        app.use(plugin);
        app.use(PrimeVue, {
            ripple: false,
            theme: {
                preset,
                options: { darkModeSelector: '.app-dark', cssLayer: { name: 'primevue', order: 'theme, base, primevue' } },
            },
            locale: {
                emptyMessage: 'Tidak ada data',
                emptyFilterMessage: 'Tidak ada hasil',
                accept: 'Ya',
                reject: 'Batal',
                close: 'Tutup',
                clear: 'Hapus',
                apply: 'Terapkan',
            },
        });
        app.use(ToastService);
        app.use(ConfirmationService);
        app.directive('tooltip', Tooltip);

        for (const [name, component] of Object.entries(primeComponents)) {
            app.component(name, component);
        }

        app.mount(el);
    },

    progress: { color: '#c62a27', showSpinner: false },
});
