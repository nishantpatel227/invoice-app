<script setup lang="ts">
// Header for public reading pages (pricing, privacy, terms)
import InvoLeafLogo from '@/Components/InvoLeafLogo.vue';
import { dashboard, login, pricing, privacy, terms } from '@/routes';
import { Link, usePage } from '@inertiajs/vue3';

withDefaults(defineProps<{ width?: string }>(), { width: 'max-w-3xl' });
const user = usePage().props.auth?.user;
const links = [
    { label: 'Pricing', href: pricing().url },
    { label: 'Privacy', href: privacy().url },
    { label: 'Terms', href: terms().url },
];
</script>

<template>
    <header class="border-b border-border">
        <div class="mx-auto flex items-center justify-between gap-2 px-6 py-5" :class="width">
            <Link href="/" class="shrink-0 text-foreground" aria-label="InvoLeaf home"><InvoLeafLogo class="logo-draw h-7 w-auto" /></Link>
            <nav class="flex items-center gap-1 text-sm">
                <Link
                    v-for="l in links"
                    :key="l.href"
                    :href="l.href"
                    class="hidden rounded-lg px-3 py-1.5 text-muted-foreground first:inline-block hover:bg-muted hover:text-foreground sm:inline-block"
                    >{{ l.label }}</Link
                >
                <Link v-if="user" :href="dashboard().url" class="btn-secondary btn-sm ml-2">Dashboard</Link>
                <Link v-else :href="login().url" class="btn-secondary btn-sm ml-2">Sign in</Link>
            </nav>
        </div>
    </header>
</template>
