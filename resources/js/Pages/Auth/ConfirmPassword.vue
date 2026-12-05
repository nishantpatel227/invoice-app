<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import Field from '@/Components/ui/Field.vue';
import passwordRoutes from '@/routes/password';

const form = useForm({ password: '' });
const submit = () => form.post(passwordRoutes.confirm.store().url, { onFinish: () => form.reset() });
</script>

<template>
    <GuestLayout title="Confirm it's you" subtitle="This is a secure area. Enter your password to continue.">
        <form class="grid gap-4" @submit.prevent="submit">
            <Field label="Password" for="password" :error="form.errors.password"
                ><input
                    id="password"
                    v-model="form.password"
                    type="password"
                    class="field"
                    :class="form.errors.password && 'field-err'"
                    required
                    autofocus
                    autocomplete="current-password"
            /></Field>
            <button type="submit" class="btn-primary btn-lg mt-2 w-full" :disabled="form.processing">Confirm</button>
        </form>
    </GuestLayout>
</template>
