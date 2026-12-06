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
    title: (title) => (title ? `${title} · Yifang Blog` : 'Yifang Blog'),

    resolve: (name) =>
        resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')).then((module) => {
            // Layout persisten: halaman Auth/* & Error memakai layout tamu, lainnya layout panel
            module.default.layout ??= name.startsWith('Auth/') || name === 'Error' ? GuestLayout : AppLayout;
            return module;
        }),

    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) });
        const zh = props.initialPage.props.app?.locale === 'zh';

        app.use(plugin);
        app.use(PrimeVue, {
            ripple: false,
            theme: {
                preset,
                options: { darkModeSelector: '.app-dark', cssLayer: { name: 'primevue', order: 'theme, base, primevue' } },
            },
            locale: {
                emptyMessage: zh ? '没有数据' : 'No data',
                emptyFilterMessage: zh ? '没有结果' : 'No results',
                accept: zh ? '确定' : 'Yes',
                reject: zh ? '取消' : 'Cancel',
                close: zh ? '关闭' : 'Close',
                clear: zh ? '清除' : 'Clear',
                apply: zh ? '应用' : 'Apply',
                firstPageLabel: zh ? '第一页' : 'First page',
                lastPageLabel: zh ? '最后一页' : 'Last page',
                nextPageLabel: zh ? '下一页' : 'Next page',
                prevPageLabel: zh ? '上一页' : 'Previous page',
                rowsPerPageLabel: zh ? '每页行数' : 'Rows per page',
                jumpToPageDropDownLabel: zh ? '跳转到页面' : 'Jump to page',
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
