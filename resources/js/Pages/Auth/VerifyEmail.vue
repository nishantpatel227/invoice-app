<script setup lang="ts">
import { computed } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { dashboard, logout } from '@/routes';
import verificationRoutes from '@/routes/verification';

const props = defineProps({ status: String });
const form = useForm({});
const sent = computed(() => props.status === 'verification-link-sent');
const email = computed(() => usePage().props.auth.user?.email);
</script>

<template>
    <GuestLayout title="Check your email" :subtitle="`We sent a verification link to ${email}. Click it to start sending invoices.`">
        <div v-if="sent" class="mb-6 rounded-md bg-pill px-4 py-3 text-pill-foreground">A new link is on its way.</div>
        <form @submit.prevent="form.post(verificationRoutes.send().url)">
            <button type="submit" class="btn-duo w-full" :disabled="form.processing">Resend the link</button>
        </form>
        <p class="mt-8 flex justify-between">
            <Link :href="dashboard().url" class="tap-area text-primary hover:underline">Continue to dashboard</Link
            ><Link :href="logout().url" method="post" as="button" class="text-muted-foreground hover:text-foreground">Sign out</Link>
        </p>
    </GuestLayout>
</template>
