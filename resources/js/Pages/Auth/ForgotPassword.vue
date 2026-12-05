<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import Field from '@/Components/ui/Field.vue';
import { login } from '@/routes';
import passwordRoutes from '@/routes/password';

defineProps({ status: String });
const form = useForm({ email: '' });
</script>

<template>
    <GuestLayout title="Reset your password" subtitle="Enter your email and we'll send you a link to choose a new password.">
        <div v-if="status" class="mb-5 rounded-lg bg-(--paid-bg) px-4 py-3 text-sm text-(--paid-fg)">{{ status }}</div>
        <form class="grid gap-4" @submit.prevent="form.post(passwordRoutes.email().url)">
            <Field label="Email" for="email" :error="form.errors.email">
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    class="field"
                    :class="form.errors.email && 'field-err'"
                    required
                    autofocus
                    autocomplete="username"
                />
            </Field>
            <button type="submit" class="btn-primary btn-lg mt-2 w-full" :disabled="form.processing">Email me a reset link</button>
        </form>
        <p class="mt-8 text-center text-sm text-muted-foreground">
            <Link :href="login().url" class="font-medium text-primary hover:underline">Back to sign in</Link>
        </p>
    </GuestLayout>
</template>
