import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { toast } from './lib/toast';

const appName = import.meta.env.VITE_APP_NAME || 'InvoFlow';

// Server toasts: Controller::toast() sends Inertia flash data
router.on('flash', (event) => {
    const t = event.detail.flash?.toast;
    if (!t?.message) return;
    const action = t.action && {
        label: t.action.label,
        run: () => router.visit(t.action.url, { method: t.action.method ?? 'get', data: t.action.data ?? {}, preserveScroll: true }),
    };
    toast(t.message, { type: t.type ?? 'success', action, duration: action ? 8000 : undefined });
});

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#38bdf8',
        delay: 150,
    },
});
