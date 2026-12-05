<script setup lang="ts">
import { ref, watch } from 'vue';
import axios from 'axios';
import Modal from './Modal.vue';
import Field from './Field.vue';
import { confirmState } from '@/lib/confirmPassword';
import passwordRoutes from '@/routes/password';

const password = ref('');
const error = ref('');
const busy = ref(false);

watch(
    () => confirmState.open,
    (open, was) => {
        if (open) {
            password.value = '';
            error.value = '';
        } else if (was && confirmState.reject) {
            confirmState.reject(new Error('cancelled'));
            confirmState.reject = null;
        }
    },
);

async function submit() {
    busy.value = true;
    error.value = '';
    try {
        await axios.post(passwordRoutes.confirm.store().url, { password: password.value });
        const resolve = confirmState.resolve;
        confirmState.reject = null;
        confirmState.open = false;
        resolve?.(true);
    } catch (e) {
        error.value =
            (e as { response?: { data?: { errors?: { password?: string[] } } } }).response?.data?.errors?.password?.[0] ??
            'That password is incorrect.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Modal v-model:open="confirmState.open" title="Confirm it's you" description="Enter your password to change your security settings.">
        <form class="grid gap-4" @submit.prevent="submit">
            <Field label="Password" for="cp-pw" :error="error"
                ><input
                    id="cp-pw"
                    v-model="password"
                    type="password"
                    class="field"
                    :class="error && 'field-err'"
                    autocomplete="current-password"
                    autofocus
            /></Field>
            <div class="flex justify-end gap-3">
                <button type="button" class="btn-secondary" @click="confirmState.open = false">Cancel</button
                ><button type="submit" class="btn-primary" :disabled="busy || !password">Confirm</button>
            </div>
        </form>
    </Modal>
</template>
