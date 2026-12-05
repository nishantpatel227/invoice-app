<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import Field from '@/Components/ui/Field.vue';
import passwordRoutes from '@/routes/password';

const props = defineProps({ email: { type: String, required: true }, token: { type: String, required: true } });
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
const submit = () => form.post(passwordRoutes.update().url, { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <GuestLayout title="Choose a new password">
        <form class="grid gap-4" @submit.prevent="submit">
            <Field label="Email" for="email" :error="form.errors.email"
                ><input id="email" v-model="form.email" type="email" class="field" required autocomplete="username"
            /></Field>
            <Field label="New password" for="password" hint="At least 8 characters." :error="form.errors.password"
                ><input
                    id="password"
                    v-model="form.password"
                    type="password"
                    class="field"
                    :class="form.errors.password && 'field-err'"
                    required
                    autofocus
                    autocomplete="new-password"
            /></Field>
            <Field label="Confirm password" for="password_confirmation" :error="form.errors.password_confirmation"
                ><input
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    type="password"
                    class="field"
                    required
                    autocomplete="new-password"
            /></Field>
            <button type="submit" class="btn-primary btn-lg mt-2 w-full" :disabled="form.processing">Save new password</button>
        </form>
    </GuestLayout>
</template>
