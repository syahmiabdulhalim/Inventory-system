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
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
                shop: ['Geist', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                board: '#117A3B',
                bar: '#16A34A',
                mist: '#F4F5F4',
                ink: '#1A1D1B',
                steel: '#5D6560',
                rule: '#E3E6E4',
                reorder: '#C2321F',
                warn: '#D97706',
            },
            backgroundImage: {
                hatch: 'repeating-linear-gradient(135deg, #DDE1DE 0 3px, #F4F5F4 3px 6px)',
            },
        },
    },

    plugins: [forms],
};
