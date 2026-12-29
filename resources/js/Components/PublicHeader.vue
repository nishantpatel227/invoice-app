<script setup lang="ts">
// The same header on every public page
import InvoLeafLogo from '@/Components/InvoLeafLogo.vue';
import { dashboard, login, pricing } from '@/routes';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const user = computed(() => usePage().props.auth?.user);
</script>

<template>
    <header class="hero-ink relative z-sticky mx-auto flex w-full max-w-7xl items-center justify-between gap-2 px-4 py-3 sm:px-8 sm:py-6">
        <Link href="/" class="shrink-0" aria-label="InvoLeaf home"><InvoLeafLogo class="h-7 w-auto sm:h-8" /></Link>
        <nav class="flex items-center gap-1 text-base font-medium sm:gap-3" aria-label="Account">
            <Link :href="pricing().url" class="inline-flex min-h-12 items-center px-1.5 underline-offset-4 hover:underline max-[22rem]:hidden sm:px-3"
                >Pricing</Link
            >
            <Link v-if="user" :href="dashboard().url" class="btn-duo btn-md px-4 sm:px-5">Dashboard</Link>
            <Link v-else :href="login().url" class="btn-duo btn-md">Sign in</Link>
        </nav>
    </header>
</template>
