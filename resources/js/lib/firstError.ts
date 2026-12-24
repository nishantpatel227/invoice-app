import { router } from '@inertiajs/vue3';

/** A form that didn't save: bring its first error into view and put the cursor in that box. */
export function showFirstError() {
    router.on('error', () => {
        setTimeout(() => {
            const errors = [...document.querySelectorAll<HTMLElement>('.err, .field-err')].filter((el) => el.checkVisibility());
            if (!errors.length) return;
            const box = errors[0].matches('.field') ? errors[0] : errors[0].closest('.fld')?.querySelector<HTMLElement>('.field');
            box?.focus({ preventScroll: true });
            const { top, bottom } = errors[0].getBoundingClientRect();
            // Clear of the top bar and, on phones, the bar at the bottom
            if (top < 80 || bottom > innerHeight - 170) errors[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
        }, 50);
    });
}
