import { router } from '@inertiajs/vue3';

/**
 * Shows that the app is working: the logo's leaf sways while a page loads (html[data-loading]),
 * and the button that was pressed gets a spinner while its form saves ([aria-busy], see app.css).
 */
export function showBusy() {
    let pressed: Element | null = null;
    let pressedAt = 0;
    let timer: number | undefined;
    const press = (el: Element | null | undefined) => {
        if (!el) return;
        pressed = el;
        pressedAt = performance.now();
    };
    // Safari does not focus a clicked button, so remember it here. Submit also covers the Enter key.
    document.addEventListener('click', (e) => press((e.target as Element).closest?.('button')), true);
    document.addEventListener('submit', (e) => press(e.submitter), true);

    const clear = () => {
        clearTimeout(timer);
        delete document.documentElement.dataset.loading;
        document.querySelectorAll('button[aria-busy]').forEach((b) => b.removeAttribute('aria-busy'));
    };
    router.on('start', ({ detail: { visit } }) => {
        if (visit.async || visit.prefetch) return;
        clear();
        timer = window.setTimeout(() => (document.documentElement.dataset.loading = ''), 150);
        if (visit.method !== 'get' && performance.now() - pressedAt < 1000) pressed?.setAttribute('aria-busy', 'true');
    });
    router.on('finish', ({ detail: { visit } }) => {
        if (!visit.async && !visit.prefetch) clear();
    });
}
