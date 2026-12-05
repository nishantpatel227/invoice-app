<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import Field from '@/Components/ui/Field.vue';
import twoFactorRoutes from '@/routes/two-factor';

const recovery = ref(false);
const form = useForm({ code: '', recovery_code: '' });
const input = ref<HTMLInputElement | null>(null);

function toggle() {
    recovery.value = !recovery.value;
    form.reset();
    form.clearErrors();
    nextTick(() => input.value?.focus());
}
const submit = () => form.post(twoFactorRoutes.login.store().url, { onError: () => form.reset() });
</script>

<template>
    <GuestLayout
        title="Two-factor sign-in"
        :subtitle="recovery ? 'Enter one of your recovery codes. Each one works once.' : 'Enter the 6-digit code from your authenticator app.'"
    >
        <form class="grid gap-4" @submit.prevent="submit">
            <Field v-if="!recovery" label="Authentication code" for="code" :error="form.errors.code">
                <input
                    id="code"
                    ref="input"
                    v-model="form.code"
                    class="field num text-center text-xl tracking-[0.4em]"
                    :class="form.errors.code && 'field-err'"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="6"
                    autofocus
                />
            </Field>
            <Field v-else label="Recovery code" for="recovery_code" :error="form.errors.recovery_code">
                <input
                    id="recovery_code"
                    ref="input"
                    v-model="form.recovery_code"
                    class="field font-mono"
                    :class="form.errors.recovery_code && 'field-err'"
                    autocomplete="off"
                />
            </Field>
            <button type="submit" class="btn-primary btn-lg mt-2 w-full" :disabled="form.processing">Verify and sign in</button>
        </form>
        <p class="mt-6 text-center text-sm">
            <button type="button" class="text-primary hover:underline" @click="toggle">
                {{ recovery ? 'Use an authentication code' : 'Lost your phone? Use a recovery code' }}
            </button>
        </p>
    </GuestLayout>
</template>
