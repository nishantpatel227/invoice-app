import { reactive } from 'vue';

// Toasts shown by <Toaster>. Server toasts arrive as Inertia flash data (see Controller::toast).
export type ToastType = 'success' | 'error' | 'info';
export interface ToastAction {
    label: string;
    run: () => void;
}
export interface Toast {
    id: number;
    type: ToastType;
    message: string;
    description: string;
    action: ToastAction | null;
}
interface ToastOptions {
    type?: ToastType;
    description?: string;
    action?: ToastAction | null;
    duration?: number;
}

export const toasts = reactive<Toast[]>([]);
let id = 0;

export function toast(message: string, { type = 'success', description = '', action = null, duration = 4000 }: ToastOptions = {}): number {
    const t: Toast = { id: ++id, type, message, description, action };
    toasts.push(t);
    if (duration) setTimeout(() => dismiss(t.id), duration);
    return t.id;
}

export function dismiss(toastId: number): void {
    const i = toasts.findIndex((t) => t.id === toastId);
    if (i !== -1) toasts.splice(i, 1);
}
