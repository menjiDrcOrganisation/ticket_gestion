import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/**
 * Thème Kimia Ticket (charte graphique v1, novembre 2026) appliqué à la structure TailAdmin.
 * Jetons : kimia-red #FF0000 · red-action #D10000 · red-pressed #A80000 · noir-kimia #0A0A0B
 */
/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
        './app/Enums/**/*.php',
    ],
    darkMode: 'class',
    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
                display: ['Poppins', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                kimia: {
                    red: '#FF0000',
                    action: '#D10000',
                    pressed: '#A80000',
                    text: '#D10000',
                    soft: '#FFE8E8',
                    noir: '#0A0A0B',
                },
                ink: { DEFAULT: '#0A0A0B', muted: '#5C5C5C' },
                surface: { DEFAULT: '#FFFFFF', raised: '#F6F4F1', night: '#0A0A0B', 'night-raised': '#17171A' },
                line: { DEFAULT: '#E4E1DC', night: '#2A2A2E' },
                success: { DEFAULT: '#0B7A45', night: '#3DD68C', soft: '#E3F4EB' },
                warning: { DEFAULT: '#9A5B00', night: '#F5A524', soft: '#FDF1DC' },
                // TailAdmin
                stroke: '#E4E1DC',
                bodydark: '#A3A3A3',
                graydark: '#1F1F23',
            },
            borderRadius: { ticket: '24px' },
            spacing: { 72.5: '18.125rem' },
            boxShadow: {
                card: '0 1px 2px rgba(10,10,11,0.04), 0 1px 1px rgba(10,10,11,0.02)',
                pop: '0 12px 32px -12px rgba(10,10,11,0.25)',
            },
            zIndex: { 999: '999', 9999: '9999' },
        },
    },
    plugins: [forms],
};
