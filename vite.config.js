import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/game/play.js',
                'resources/js/game/battle.js',
                'resources/js/game/contest.js',
                'resources/js/pages/home.js',
                'resources/js/pages/group.js',
                'resources/js/pages/lobby.js',
                'resources/js/pages/messages.js',
            ],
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
