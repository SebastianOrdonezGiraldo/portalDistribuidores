import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            colors: {
                brand: {
                    primary: '#36B1BB',
                    dark: '#0f6268',
                    hover: '#2f9ca5',
                    ink: '#050200',
                    canvas: '#FFFFFF',
                },
                // Semantic storefront colors: each one has a single meaning.
                tier: {
                    DEFAULT: '#B45309', // tier (Oro) price text
                    soft: '#FFFBEB', // tier price background
                    line: '#FDE68A', // tier price border
                },
                stock: {
                    ok: '#047857',
                    out: '#B91C1C',
                },
                warn: {
                    DEFAULT: '#B45309',
                    soft: '#FFFBEB',
                },
                state: {
                    pending: '#B45309',
                    processing: '#0369A1',
                    approved: '#166534',
                    sent: '#1D4ED8',
                    delivered: '#047857',
                    canceled: '#B91C1C',
                    error: '#991B1B',
                },
            },
            fontFamily: {
                sans: ['IBM Plex Sans', ...defaultTheme.fontFamily.sans],
                display: ['Sora', ...defaultTheme.fontFamily.sans],
            },
            borderRadius: {
                // Three radii: md 6px (controls), lg 8px (cards), xl 10px (panels).
                // 2xl/3xl are kept as aliases of xl so older markup stays consistent.
                md: '0.375rem',
                lg: '0.5rem',
                xl: '0.625rem',
                '2xl': '0.625rem',
                '3xl': '0.625rem',
            },
            boxShadow: {
                soft: '0 1px 2px rgba(15, 23, 42, 0.06)',
                panel: '0 1px 2px rgba(15, 23, 42, 0.06), 0 4px 12px -6px rgba(15, 23, 42, 0.12)',
            },
        },
    },

    // Only element base styles: with the default strategy the plugin also emits
    // .form-input/.form-select/... in the utilities layer (Tailwind 4), which
    // overrides our component classes of the same name (e.g. square inputs).
    plugins: [forms({ strategy: 'base' })],
};
