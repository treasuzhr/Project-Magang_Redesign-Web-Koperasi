import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/filament/admin/theme.css', 'resources/js/filament/admin-queue.js', 'resources/js/filament/news-draft.js', 'resources/css/app.css', 'resources/css/news-detail.css', 'resources/js/app.js', 'resources/css/products.css', 'resources/js/products.js', 'resources/js/cart.js', 'resources/js/member-realtime.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
