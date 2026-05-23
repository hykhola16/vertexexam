import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

export default defineConfig({
    plugins: [
        react(),
        laravel({
            input: {
                'resources/css/app.css': 'resources/css/app.css',
                'resources/js/app.js': 'resources/js/app.js',
                'resources/js/student-app.jsx': 'resources/js/student-app.jsx',
            },
            refresh: true,
        }),
    ],
    build: {
        chunkSizeWarningLimit: 650,
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (!id.includes('node_modules')) {
                        return;
                    }

                    if (id.includes('recharts')) {
                        return 'vendor-charts';
                    }

                    if (id.includes('lucide-react')) {
                        return 'vendor-icons';
                    }

                    if (id.includes('react') || id.includes('scheduler')) {
                        return 'vendor-react';
                    }

                    if (id.includes('axios') || id.includes('pusher-js') || id.includes('laravel-echo')) {
                        return 'vendor-network';
                    }
                },
            },
        },
    },
});
