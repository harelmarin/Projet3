import {
    defineConfig
} from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from "@tailwindcss/vite";
import react from '@vitejs/plugin-react';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.jsx'],
            refresh: true,
        }),
        tailwindcss(),
        react(),
    ],
    server: {
        cors: true,
    },
    test: {
        environment: 'happy-dom',
        globals: true,
        setupFiles: 'resources/js/setupTests.js',
        env: {
            VITE_API_URL: 'http://localhost/api/v1',
        },
    },
});
