<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import ConfirmPasswordModal from '@/Components/ui/ConfirmPasswordModal.vue';
import InvoLeafMark from '@/Components/InvoLeafMark.vue';
import IdleTimeout from '@/Components/ui/IdleTimeout.vue';
import Toaster from '@/Components/ui/Toaster.vue';
import { dashboard } from '@/routes';
import { changes } from '@/routes/admin';
import backups from '@/routes/admin/backups';
import usersRoutes from '@/routes/admin/users';

// The owner's private area (#201). It has its own plain frame, so it's never mistaken for a customer's account.
defineProps<{ title: string }>();
const page = usePage();
const nav = [
    { label: 'Users', href: usersRoutes.index().url, on: () => page.component.startsWith('Admin/Users') },
    { label: 'Changes', href: changes().url, on: () => page.component === 'Admin/Changes' },
    { label: 'Backups', href: backups.show().url, on: () => page.component === 'Admin/Backups' },
];
</script>

<template>
    <Head :title="`${title} · Admin`" />
    <div class="min-h-screen">
        <header class="border-b border-border bg-card">
            <div class="mx-auto flex h-14 max-w-6xl items-center justify-between gap-4 px-4 sm:px-8">
                <Link :href="usersRoutes.index().url" class="flex items-center gap-2 font-semibold whitespace-nowrap"
                    ><InvoLeafMark class="h-6 w-6" />InvoLeaf admin</Link
                >
                <Link :href="dashboard().url" class="btn-ghost btn-sm"><ArrowLeft class="ic" />My account</Link>
            </div>
        </header>
        <nav class="border-b border-border" aria-label="Admin">
            <div class="mx-auto flex max-w-6xl gap-6 px-4 text-sm font-medium sm:px-8">
                <Link
                    v-for="n in nav"
                    :key="n.label"
                    :href="n.href"
                    class="border-b-2 py-3"
                    :class="n.on() ? 'border-primary text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground'"
                    :aria-current="n.on() ? 'page' : undefined"
                    >{{ n.label }}</Link
                >
            </div>
        </nav>
        <main class="mx-auto max-w-6xl px-4 py-6 sm:px-8 sm:py-8"><slot /></main>
    </div>
    <Toaster />
    <ConfirmPasswordModal />
    <IdleTimeout />
</template>
