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
                shop: ['Archivo', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                board: '#0F5C4A',
                mist: '#F3F6F4',
                ink: '#16231F',
                steel: '#5B6B66',
                rule: '#D3DCD8',
                reorder: '#C2321F',
            },
        },
    },

    plugins: [forms],
};
