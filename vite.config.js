import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import vuetify from 'vite-plugin-vuetify';
import { VitePWA } from 'vite-plugin-pwa';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/app.js'],
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        // Bundles only the Vuetify components and styles the app actually uses.
        vuetify({ autoImport: true }),
        VitePWA({
            // Ask before updating, so a reload never interrupts someone mid-scan.
            registerType: 'prompt',
            injectRegister: false,
            // The files are built into public/build, but Laravel serves sw.js and the
            // manifest from the site root (see routes/web.php) so the worker controls every page.
            base: '/',
            buildBase: '/',
            scope: '/',
            manifest: {
                name: 'WarePro WMS',
                short_name: 'WarePro',
                description: 'Warehouse management',
                start_url: '/',
                scope: '/',
                display: 'standalone',
                orientation: 'any',
                background_color: '#ffffff',
                theme_color: '#0B2A5B',
                icons: [
                    { src: '/icons/icon-192.png', sizes: '192x192', type: 'image/png' },
                    { src: '/icons/icon-512.png', sizes: '512x512', type: 'image/png' },
                    { src: '/icons/icon-maskable-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
                ],
            },
            workbox: {
                // One file, so nothing has to be fetched relative to the worker's URL.
                inlineWorkboxRuntime: true,
                // Push notifications: shown and opened by public/push-handler.js.
                importScripts: ['/push-handler.js'],
                globPatterns: ['**/*.{js,css,woff2,svg}'],
                // Precache entries are built relative to public/build; prefix them so they resolve from /.
                modifyURLPrefix: { '': '/build/' },
                cleanupOutdatedCaches: true,
                navigateFallback: null,
                runtimeCaching: [
                    {
                        // Page loads: use the network, fall back to the last shell if offline.
                        // API calls are deliberately not cached, so stock figures are always live.
                        urlPattern: ({ request, url }) => request.mode === 'navigate'
                            && !url.pathname.startsWith('/api/'),
                        handler: 'NetworkFirst',
                        options: {
                            cacheName: 'app-shell',
                            networkTimeoutSeconds: 3,
                        },
                    },
                    {
                        urlPattern: ({ url }) => url.pathname.startsWith('/icons/'),
                        handler: 'CacheFirst',
                        options: { cacheName: 'icons' },
                    },
                ],
            },
        }),
    ],
    build: {
        rolldownOptions: {
            output: {
                // Keep framework code in its own long-lived chunk, separate from app code that changes often.
                codeSplitting: {
                    groups: [
                        { name: 'vuetify', test: /node_modules[\\/]vuetify/ },
                        // Loaded only when the camera or a label is first used, never on page load.
                        { name: 'zxing', test: /node_modules[\\/]@zxing/ },
                        { name: 'jsbarcode', test: /node_modules[\\/]jsbarcode/ },
                        { name: 'vendor', test: /node_modules/ },
                    ],
                },
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
