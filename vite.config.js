import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        vue(),
        laravel({
            input: [
                'resources/sass/app.scss',
                'resources/js/app.js',
                'resources/js/wall-vue/main.js',
            ],
            refresh: true,
        }),
    ],
    css: {
        preprocessorOptions: {
            // Avisos do Sass vindos de dependências (Bootstrap) ficam calados; os do nosso SCSS continuam aparecendo.
            scss: { quietDeps: true },
        },
    },
    build: {
        rollupOptions: {
            output: {
                // O worker do pdf.js (miniatura de PDF, resources/js/ops/pdf-thumb.js) vem como .mjs, e servidor sem esse tipo
                // cadastrado entrega como binário (o navegador recusa). Saindo como .js, qualquer servidor manda como JavaScript.
                assetFileNames: (asset) => (asset.name?.endsWith('.mjs') ? 'assets/[name]-[hash].js' : 'assets/[name]-[hash][extname]'),
            },
        },
    },
});
