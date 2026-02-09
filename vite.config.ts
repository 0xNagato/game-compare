import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

const isProduction = process.env.NODE_ENV === 'production';

export default defineConfig({
    server: {
        host: '127.0.0.1',
        port: 5173,
        strictPort: true,
        https: false,
        origin: 'http://127.0.0.1:5173',
        cors: {
            origin: 'http://127.0.0.1:8000',
            credentials: true,
        },
        hmr: {
            protocol: 'ws',
            host: '127.0.0.1',
        },
    },
    build: {
        chunkSizeWarningLimit: 1000,
        manifest: 'manifest.json',
        outDir: 'public/build',
        rollupOptions: {
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            output: {
                manualChunks(id) {
                    if (!id.includes('node_modules')) {
                        return;
                    }

                    // 3D / Spatial Dependencies (Heavy) - Keep isolated
                    if (
                        id.includes('three') ||
                        id.includes('@react-three') ||
                        id.includes('@monogrid') ||
                        id.includes('camera-controls') ||
                        id.includes('maath') ||
                        id.includes('meshline') ||
                        id.includes('stats-gl') ||
                        id.includes('troika')
                    ) {
                        return 'spatial';
                    }

                    // Charting - Keep isolated
                    if (id.includes('apexcharts') || id.includes('react-apexcharts')) {
                        return 'charts';
                    }

                    // Put everything else in vendor to avoid React/Inertia initialization issues
                    return 'vendor';
                },
            },
        },
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            ssr: 'resources/js/ssr.tsx',
            refresh: true,
        }),
        react({
            // babel: {
            //     plugins: ['babel-plugin-react-compiler'],
            // },
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
    ],
    esbuild: {
        jsx: 'automatic',
    },
});