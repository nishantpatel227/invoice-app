import { reactive } from 'vue';
import axios from 'axios';

// Sensitive actions (two-factor, passkeys) need a recent password confirmation.
// confirmPassword() resolves once confirmed, asking only when the server says it's needed.
export const confirmState = reactive({ open: false, resolve: null, reject: null });

export async function confirmPassword() {
    const { data } = await axios.get(route('password.confirmation'));
    if (data.confirmed) return true;
    return new Promise((resolve, reject) => Object.assign(confirmState, { open: true, resolve, reject }));
}
