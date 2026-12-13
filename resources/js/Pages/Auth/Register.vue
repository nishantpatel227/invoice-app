<script setup lang="ts">
import { ref } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { Eye, EyeOff } from 'lucide-vue-next';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import Field from '@/Components/ui/Field.vue';
import SocialButtons from '@/Components/ui/SocialButtons.vue';
import TurnstileWidget from '@/Components/ui/TurnstileWidget.vue';
import { login, register, privacy, terms } from '@/routes';

withDefaults(defineProps<{ socialProviders?: { key: string; label: string }[]; turnstileSiteKey?: string | null }>(), {
    socialProviders: () => [],
    turnstileSiteKey: null,
});

// From the paid plan's "Start your free trial" (/register?trial=1): the trial starts with the account
const trial = new URLSearchParams(usePage().url.split('?')[1] ?? '').has('trial');
const form = useForm({ name: '', email: '', password: '', password_confirmation: '', 'cf-turnstile-response': '', trial });
const show = ref(false);
const turnstile = ref<InstanceType<typeof TurnstileWidget> | null>(null);
const submit = () =>
    form.post(register().url, {
        onError: () => turnstile.value?.reset(), // each check token works once
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
</script>

<template>
    <GuestLayout
        title="Create your account"
        :subtitle="trial ? 'Your free trial of the paid plan starts with your account. No card needed.' : 'Free to use. No card needed.'"
    >
        <p class="mb-4 text-sm text-muted-foreground">
            By creating an account, you agree to the
            <a class="text-primary underline" :href="terms().url" target="_blank" rel="noopener">Terms of Service</a>, including the limits of
            liability and service closure provisions. See the
            <a class="text-primary underline" :href="privacy().url" target="_blank" rel="noopener">Privacy Policy</a> for how we handle data,
            including processing outside Canada.
        </p>
        <SocialButtons :providers="socialProviders" />
        <form class="grid gap-4" @submit.prevent="submit">
            <Field label="Your name or business name" for="name" hint="Shown on your invoices. You can change it later." :error="form.errors.name">
                <input id="name" v-model="form.name" class="field" :class="form.errors.name && 'field-err'" required autofocus autocomplete="name" />
            </Field>
            <Field label="Email" for="email" :error="form.errors.email">
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    class="field"
                    :class="form.errors.email && 'field-err'"
                    required
                    autocomplete="username"
                />
            </Field>
            <Field
                label="Password"
                for="password"
                hint="At least 8 characters, and not one that has appeared in a data breach."
                :error="form.errors.password"
            >
                <div class="relative">
                    <input
                        id="password"
                        v-model="form.password"
                        :type="show ? 'text' : 'password'"
                        class="field pr-10"
                        :class="form.errors.password && 'field-err'"
                        required
                        autocomplete="new-password"
                    />
                    <button
                        type="button"
                        class="absolute top-1/2 right-2 -translate-y-1/2 rounded p-1 text-muted-foreground hover:text-foreground"
                        :aria-label="show ? 'Hide password' : 'Show password'"
                        @click="show = !show"
                    >
                        <EyeOff v-if="show" class="ic" /><Eye v-else class="ic" />
                    </button>
                </div>
            </Field>
            <Field label="Confirm password" for="password_confirmation" :error="form.errors.password_confirmation">
                <input
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    :type="show ? 'text' : 'password'"
                    class="field"
                    required
                    autocomplete="new-password"
                />
            </Field>
            <div v-if="turnstileSiteKey">
                <TurnstileWidget ref="turnstile" v-model="form['cf-turnstile-response']" :site-key="turnstileSiteKey" />
                <p v-if="form.errors['cf-turnstile-response']" class="err" role="alert">{{ form.errors['cf-turnstile-response'] }}</p>
            </div>
            <button type="submit" class="btn-primary btn-lg mt-2 w-full" :disabled="form.processing">Create account</button>
        </form>
        <p class="mt-8 text-center text-sm text-muted-foreground">
            Already have an account? <Link :href="login().url" class="font-medium text-primary hover:underline">Sign in</Link>
        </p>
    </GuestLayout>
</template>
