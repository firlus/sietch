import '../css/app.css';

import { createInertiaApp, router, type ResolvedComponent } from '@inertiajs/react';
import { echo } from '@inertiajs/react/echo';
import { configureEcho } from '@laravel/echo-react';
import { createRoot } from 'react-dom/client';
import { installShortcutListener } from '@/lib/shortcuts';

// Reverb client settings come from the server at runtime (see app.blade.php), so the
// same build works on every self-hosted domain.
const reverb = window.SietchConfig.reverb;

configureEcho({
    broadcaster: 'reverb',
    key: reverb.key,
    wsHost: reverb.host,
    wsPort: reverb.port,
    wssPort: reverb.port,
    forceTLS: reverb.scheme === 'https',
    enabledTransports: ['ws', 'wss'],
});

installShortcutListener();

// Links prefetch their page on hover, and the cached response carries the shared props of
// that moment (e.g. the sidebar's project list). Any change makes those snapshots stale:
// drop them after every saved mutation and on every live update from agents or other tabs.
router.on('finish', (event) => {
    if (event.detail.visit.method !== 'get') {
        router.flushAll();
    }
});
router.on('live', () => router.flushAll());

const pages = import.meta.glob<{ default: ResolvedComponent }>('./pages/**/*.tsx');

createInertiaApp({
    title: (title) => (title ? `${title} · Sietch` : 'Sietch'),
    resolve: async (name) => {
        const page = pages[`./pages/${name}.tsx`];
        if (!page) {
            throw new Error(`Seite „${name}“ nicht gefunden.`);
        }

        return (await page()).default;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: false,
    live: echo(),
});
