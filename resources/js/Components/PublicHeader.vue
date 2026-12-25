<script setup lang="ts">
// The same header on every public page
import InvoLeafLogo from '@/Components/InvoLeafLogo.vue';
import { dashboard, login, pricing } from '@/routes';
import { Link, usePage } from '@inertiajs/vue3';
import { firstLogoDraw } from '@/lib/logoDraw';
import { computed } from 'vue';

const user = computed(() => usePage().props.auth?.user);
const draw = firstLogoDraw();
</script>

<template>
    <header class="hero-ink relative z-sticky mx-auto flex w-full max-w-7xl items-center justify-between px-5 py-3 sm:px-8 sm:py-5">
        <Link href="/" class="shrink-0" aria-label="InvoLeaf home"><InvoLeafLogo class="logo-draw h-7 w-auto" :class="!draw && 'drawn'" /></Link>
        <nav class="flex items-center gap-1 text-base font-medium sm:gap-3" aria-label="Account">
            <Link :href="pricing().url" class="inline-flex min-h-11 items-center px-3 underline-offset-4 hover:underline">Pricing</Link>
            <Link v-if="user" :href="dashboard().url" class="btn-duo btn-md">Dashboard</Link>
            <Link v-else :href="login().url" class="btn-duo btn-md">Sign in</Link>
        </nav>
    </header>
</template>
