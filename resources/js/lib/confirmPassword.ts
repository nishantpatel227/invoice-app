import passwordRoutes from '@/routes/password';
import axios from 'axios';
import { reactive } from 'vue';

// Sensitive actions (two-factor, passkeys) need a recent password confirmation.
// confirmPassword() resolves once confirmed, asking only when the server says it's needed.
export const confirmState = reactive<{ open: boolean; resolve: ((v: boolean) => void) | null; reject: ((e?: unknown) => void) | null }>({
    open: false,
    resolve: null,
    reject: null,
});

export async function confirmPassword() {
    const { data } = await axios.get(passwordRoutes.confirmation().url);
    if (data.confirmed) return true;
    return new Promise<boolean>((resolve, reject) => Object.assign(confirmState, { open: true, resolve, reject }));
}
