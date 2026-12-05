<script setup lang="ts">
import { computed } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { Mail } from 'lucide-vue-next';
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
        <div class="soft-brand grid place-items-center rounded-xl p-8">
            <span class="grid h-14 w-14 place-items-center rounded-2xl bg-card text-primary" style="box-shadow: var(--shadow-md)"
                ><Mail class="h-7 w-7"
            /></span>
        </div>
        <div v-if="sent" class="mt-5 rounded-lg bg-(--paid-bg) px-4 py-3 text-sm text-(--paid-fg)">A new link is on its way.</div>
        <form class="mt-6" @submit.prevent="form.post(verificationRoutes.send().url)">
            <button type="submit" class="btn-primary btn-lg w-full" :disabled="form.processing">Resend the link</button>
        </form>
        <p class="mt-8 flex justify-between text-sm">
            <Link :href="dashboard().url" class="text-primary hover:underline">Continue to dashboard</Link
            ><Link :href="logout().url" method="post" as="button" class="text-muted-foreground hover:text-foreground">Sign out</Link>
        </p>
    </GuestLayout>
</template>
