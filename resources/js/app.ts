import '../css/app.css';
import '../css/foundation.css';
import './bootstrap';

import type { Method, RequestPayload } from '@inertiajs/core';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h, type DefineComponent } from 'vue';
import { aimButtons } from './lib/aim';
import { showBusy } from './lib/busy';
import { setTimeZone } from './lib/dates';
import { showFirstError } from './lib/firstError';
import { openUpgrade } from './lib/plan';
import { paintBrowserBar, syncTheme } from './lib/theme';
import { toast } from './lib/toast';

const appName = import.meta.env.VITE_APP_NAME || 'InvoLeaf';

// Server toasts: Controller::toast() sends Inertia flash data. A paid feature on the free plan opens the upgrade dialog.
router.on('flash', (event) => {
    const upgrade = event.detail.flash?.upgrade;
    if (upgrade?.feature) openUpgrade(upgrade.feature);
    const t = event.detail.flash?.toast;
    if (!t?.message) return;
    const a = t.action;
    const action = a
        ? {
              label: a.label,
              run: () => router.visit(a.url, { method: (a.method ?? 'get') as Method, data: (a.data ?? {}) as RequestPayload, preserveScroll: true }),
          }
        : null;
    toast(t.message, { type: t.type ?? 'success', action, duration: action ? 8000 : undefined });
});

// Before the new page draws, so its dates use the business's day
router.on('beforeUpdate', (event) => setTimeZone(event.detail.page.props.timezone));

// Signing in or out applies that account's day/night choice (or the device's) without a full page load
router.on('navigate', (event) => {
    syncTheme(event.detail.page.props.auth?.user, event.detail.page.props.auth?.theme);
    paintBrowserBar();
});

showBusy();
aimButtons();
showFirstError();

createInertiaApp({
    // Another page fades in; filters and tabs on the same page change at once
    defaults: {
        visitOptions: (href, options) => ({
            viewTransition: (options.method ?? 'get') === 'get' && new URL(href, location.href).pathname !== location.pathname,
        }),
    },
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: (name) => resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob<DefineComponent>('./Pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        setTimeZone(props.initialPage.props.timezone);
        syncTheme(props.initialPage.props.auth?.user, props.initialPage.props.auth?.theme);
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
    progress: {
        delay: 150,
    },
});
