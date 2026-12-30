import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { resolve } from 'node:path';
import { defineConfig } from 'vite';

const VITE_PORT = 5174;
// Solo con un dominio HTTPS (túnel tipo ngrok): VITE_APP_URL=https://... npm run dev
const tunnelUrl = process.env.VITE_APP_URL?.startsWith('https://') ? process.env.VITE_APP_URL : undefined;

export default defineConfig(({ isSsrBuild }) => ({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx', 'resources/css/devocionalDetails.css'],
            ssr: 'resources/js/ssr.tsx',
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    esbuild: {
        jsx: 'automatic',
    },
    resolve: {
        alias: {
            'ziggy-js': resolve(__dirname, 'vendor/tightenco/ziggy'),
        },
    },
    define: {
        'process.env': {},
    },
    build: {
        rollupOptions: {
            output: {
                manualChunks: isSsrBuild ? undefined : {
                    'vendor-react':   ['react', 'react-dom', '@inertiajs/react'],
                    'vendor-tinymce': ['@tinymce/tinymce-react'],
                },
            },
        },
    },
    server: {
        host: '0.0.0.0',
        port: VITE_PORT,
        strictPort: true,
        cors: true, // ESTE ES EL SALVAVIDAS
        // Dirección de Vite, no la de Laravel (8001): de aquí carga el navegador el JS y el CSS
        origin: tunnelUrl ?? `http://localhost:${VITE_PORT}`,
        hmr: tunnelUrl ? { host: tunnelUrl.replace('https://', ''), protocol: 'wss' } : { host: 'localhost', protocol: 'ws' },
    },
}));
