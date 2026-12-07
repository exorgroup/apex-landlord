import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import path from 'node:path';

/*
 * The WORKBENCH's build (D18) and the JS tests. A host app has its own vite.config with the
 * same aliases; this is the reference for what it needs:
 *
 *   '@apex/landlord'      → vendor/exorgroup/apex-landlord/resources/js
 *   '@apex/autentica'     → vendor/exorgroup/apex-autentica/resources/js
 *   '@apex/autentica-ui'  → vendor/exorgroup/apex-autentica-ui/resources/js
 *
 * apex-ui is consumed BUILT (its package exports), never aliased to source: one Vue.
 */
const here = (p) => path.resolve(import.meta.dirname, p);

export default defineConfig({
    plugins: [
        laravel({
            input: ['workbench/resources/js/app.js'],
            // Testbench's app skeleton is the Laravel app the workbench serves.
            publicDirectory: 'vendor/orchestra/testbench-core/laravel/public',
            refresh: ['resources/js/**', 'workbench/resources/**', 'src/**', 'routes/**'],
        }),
        vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }),
    ],
    resolve: {
        dedupe: ['vue', '@inertiajs/vue3'],
        alias: {
            '@apex/landlord': here('resources/js'),
            '@apex/autentica': here('vendor/exorgroup/apex-autentica/resources/js'),
            '@apex/autentica-ui': here('vendor/exorgroup/apex-autentica-ui/resources/js'),
            'ziggy-js': here('vendor/tightenco/ziggy'),
        },
    },
    test: {
        environment: 'happy-dom',
        include: ['tests/js/**/*.test.js'],
        globals: false,
    },
});
