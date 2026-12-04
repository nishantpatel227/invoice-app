import { reactive } from 'vue';

// Toasts shown by <Toaster>. Server toasts arrive as Inertia flash data (see Controller::toast).
export const toasts = reactive([]);
let id = 0;

export function toast(message, { type = 'success', description = '', action = null, duration = 4000 } = {}) {
    const t = { id: ++id, type, message, description, action };
    toasts.push(t);
    if (duration) setTimeout(() => dismiss(t.id), duration);
    return t.id;
}

export function dismiss(toastId) {
    const i = toasts.findIndex((t) => t.id === toastId);
    if (i !== -1) toasts.splice(i, 1);
}
