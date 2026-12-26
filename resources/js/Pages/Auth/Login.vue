<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { usePasskeyVerify } from '@laravel/passkeys/vue';
import { Eye, EyeOff, Fingerprint } from 'lucide-vue-next';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import Field from '@/Components/ui/Field.vue';
import SocialButtons from '@/Components/ui/SocialButtons.vue';
import { dashboard, login, privacy, register, terms } from '@/routes';
import passwordRoutes from '@/routes/password';

withDefaults(defineProps<{ canResetPassword?: boolean; status?: string; socialProviders?: { key: string; label: string }[] }>(), {
    socialProviders: () => [],
});

const form = useForm({ email: '', password: '', remember: false });
const show = ref(false);
const submit = () => form.post(login().url, { onFinish: () => form.reset('password') });

// Passkeys: offered in the email field's autofill, or with the button
const {
    verify,
    isLoading: passkeyLoading,
    error: passkeyError,
    isSupported,
} = usePasskeyVerify({
    autofill: true,
    onSuccess: (response) => router.visit(response?.redirect ?? dashboard().url),
});
// Only after the button: autofill fails quietly in browsers that can't offer passkeys there (NotSupportedError on load)
const passkeyPressed = ref(false);
const signInWithPasskey = () => {
    passkeyPressed.value = true;
    verify();
};
const passkeyMessage = computed(() =>
    passkeyPressed.value && passkeyError.value && !/cancel|NotAllowed|abort/i.test(String(passkeyError.value))
        ? 'That passkey didn’t work. Try again, or use your password.'
        : '',
);
</script>

<template>
    <GuestLayout title="Welcome back" subtitle="Sign in to see where your money stands.">
        <div v-if="status" class="mb-5 rounded-md bg-pill px-4 py-3 text-pill-foreground">{{ status }}</div>
        <SocialButtons :providers="socialProviders" />
        <!-- A first sign-in with Google or Microsoft creates the account -->
        <p v-if="socialProviders.length" class="mb-4 text-sm text-muted-foreground">
            Signing in with Google or Microsoft for the first time creates an account. By doing so, you agree to the
            <a :href="terms().url" target="_blank" class="text-primary underline">Terms</a> and
            <a :href="privacy().url" target="_blank" class="text-primary underline">Privacy Policy</a>.
        </p>
        <form class="grid gap-4" @submit.prevent="submit">
            <Field label="Email" for="email" :error="form.errors.email">
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    class="field"
                    :class="form.errors.email && 'field-err'"
                    required
                    autofocus
                    autocomplete="username webauthn"
                />
            </Field>
            <Field for="password" :error="form.errors.password">
                <div class="mb-1.5 flex items-center justify-between">
                    <label for="password" class="lbl mb-0!">Password</label
                    ><Link v-if="canResetPassword" :href="passwordRoutes.request().url" class="tap-area text-primary hover:underline"
                        >Forgot password?</Link
                    >
                </div>
                <div class="relative">
                    <input
                        id="password"
                        v-model="form.password"
                        :type="show ? 'text' : 'password'"
                        class="field pr-12!"
                        :class="form.errors.password && 'field-err'"
                        required
                        autocomplete="current-password"
                    />
                    <button
                        type="button"
                        class="absolute top-1/2 right-1 -translate-y-1/2 rounded-md p-3 text-muted-foreground hover:text-foreground max-md:grid max-md:min-h-11 max-md:min-w-11 max-md:place-items-center"
                        :aria-label="show ? 'Hide password' : 'Show password'"
                        @click="show = !show"
                    >
                        <EyeOff v-if="show" class="ic" /><Eye v-else class="ic" />
                    </button>
                </div>
            </Field>
            <label class="flex items-center gap-2.5"
                ><input v-model="form.remember" type="checkbox" class="check h-5 w-5" />Keep me signed in on this device</label
            >
            <button type="submit" class="btn-duo mt-2 w-full" :disabled="form.processing">Sign in</button>
        </form>
        <template v-if="isSupported">
            <button type="button" class="btn-duo quiet mt-3 w-full" :disabled="passkeyLoading" @click="signInWithPasskey">
                <Fingerprint class="ic" />{{ passkeyLoading ? 'Waiting for your device…' : 'Sign in with a passkey' }}
            </button>
            <p v-if="passkeyMessage" class="err text-center">{{ passkeyMessage }}</p>
        </template>
        <p class="mt-8 text-center text-muted-foreground lg:mt-5">
            New to InvoLeaf? <Link :href="register().url" class="tap-area font-medium text-primary hover:underline">Create an account</Link>
        </p>
    </GuestLayout>
</template>
