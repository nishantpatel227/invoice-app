<script setup>
import { ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { Eye, EyeOff } from 'lucide-vue-next';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import Field from '@/Components/ui/Field.vue';

defineProps({ canResetPassword: Boolean, status: String });

const form = useForm({ email: '', password: '', remember: false });
const show = ref(false);
const submit = () => form.post(route('login'), { onFinish: () => form.reset('password') });
</script>

<template>
    <GuestLayout title="Welcome back" subtitle="Sign in to see where your money stands.">
        <div v-if="status" class="mb-5 rounded-lg bg-(--paid-bg) px-4 py-3 text-sm text-(--paid-fg)">{{ status }}</div>
        <form class="grid gap-4" @submit.prevent="submit">
            <Field label="Email" for="email" :error="form.errors.email">
                <input id="email" v-model="form.email" type="email" class="field" :class="form.errors.email && 'field-err'" required autofocus autocomplete="username" />
            </Field>
            <Field for="password" :error="form.errors.password">
                <div class="mb-1.5 flex items-center justify-between"><label for="password" class="text-sm font-medium">Password</label><Link v-if="canResetPassword" :href="route('password.request')" class="text-sm text-primary hover:underline">Forgot password?</Link></div>
                <div class="relative">
                    <input id="password" v-model="form.password" :type="show ? 'text' : 'password'" class="field pr-10" :class="form.errors.password && 'field-err'" required autocomplete="current-password" />
                    <button type="button" class="absolute top-1/2 right-2 -translate-y-1/2 rounded p-1 text-muted-foreground hover:text-foreground" :aria-label="show ? 'Hide password' : 'Show password'" @click="show = !show"><EyeOff v-if="show" class="ic" /><Eye v-else class="ic" /></button>
                </div>
            </Field>
            <label class="flex items-center gap-2.5 text-sm"><input v-model="form.remember" type="checkbox" class="h-4 w-4 rounded accent-(--primary)" />Keep me signed in on this device</label>
            <button type="submit" class="btn-primary btn-lg mt-2 w-full" :disabled="form.processing">Sign in</button>
        </form>
        <p class="mt-8 text-center text-sm text-muted-foreground">New to InvoFlow? <Link :href="route('register')" class="font-medium text-primary hover:underline">Create an account</Link></p>
    </GuestLayout>
</template>
