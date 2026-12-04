// Tema PrimeVue: preset Aura dengan warna merek Yifang (merah) dan sudut membulat modern.
import { definePreset } from '@primeuix/themes';
import Aura from '@primeuix/themes/aura';

export const preset = definePreset(Aura, {
    semantic: {
        primary: {
            50: '#fef2f2',
            100: '#fee2e2',
            200: '#fecaca',
            300: '#fca5a5',
            400: '#f87171',
            500: '#e0413d',
            600: '#c62a27',
            700: '#a32120',
            800: '#841d1d',
            900: '#6c1c1c',
            950: '#3b0a0a',
        },
        colorScheme: {
            light: {
                primary: {
                    color: '{primary.600}',
                    contrastColor: '#ffffff',
                    hoverColor: '{primary.700}',
                    activeColor: '{primary.800}',
                },
                highlight: {
                    background: '{primary.50}',
                    focusBackground: '{primary.100}',
                    color: '{primary.700}',
                    focusColor: '{primary.800}',
                },
                surface: {
                    0: '#ffffff',
                    50: '#f8fafc',
                    100: '#f1f5f9',
                    200: '#e2e8f0',
                    300: '#cbd5e1',
                    400: '#94a3b8',
                    500: '#64748b',
                    600: '#475569',
                    700: '#334155',
                    800: '#1e293b',
                    900: '#0f172a',
                    950: '#020617',
                },
            },
        },
    },
    components: {
        button: { root: { borderRadius: '0.65rem' } },
        inputtext: { root: { borderRadius: '0.65rem' } },
        select: { root: { borderRadius: '0.65rem' } },
        textarea: { root: { borderRadius: '0.65rem' } },
        password: {},
        card: { root: { borderRadius: '1rem' } },
        dialog: { root: { borderRadius: '1.1rem' } },
        datatable: {
            headerCell: { background: '{surface.50}', color: '{surface.600}' },
        },
    },
});
