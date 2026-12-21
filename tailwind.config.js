import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './app/Helpers/functions.php',
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        // Shared Anysio components (package anysio/ui): beside this project, or installed in vendor.
        '../anysio-ui/resources/views/**/*.blade.php',
        './vendor/anysio/ui/resources/views/**/*.blade.php',
        './resources/js/customer-service.js',
        './resources/js/maintenance.js',
        '../Anysio-RAG-Chatbot/resources/views/**/*.blade.php',
        './vendor/anysio/chatbot/resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            maxWidth: {
                // Shared width for app pages, header and navigation.
                // Full width so pages use the whole screen on large monitors.
                page: '100%',
            },
        },
    },

    plugins: [forms],
};
