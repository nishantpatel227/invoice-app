<script setup lang="ts">
// Closes every public page: one line on computers, two on phones
import InvoLeafLogo from '@/Components/InvoLeafLogo.vue';
import ThemeSwitch from '@/Components/ui/ThemeSwitch.vue';
import { login, pricing, privacy, terms } from '@/routes';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// The home page leaves room under the footer for the free invoice's Download bar on phones
defineProps<{ home?: boolean }>();

const page = usePage();
const links = computed(() => [
    { label: 'Pricing', href: pricing().url },
    { label: 'Privacy', href: privacy().url },
    { label: 'Terms', href: terms().url },
    ...(page.props.auth?.user ? [] : [{ label: 'Sign in', href: login().url }]),
]);
</script>

<template>
    <footer class="mt-16 canopy sm:mt-24" :class="home && 'max-lg:pb-20'">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-8 px-5 py-4 text-sm sm:px-8">
            <Link href="/" class="mr-auto" aria-label="InvoLeaf home"><InvoLeafLogo class="h-7 w-auto" /></Link>
            <nav class="flex gap-x-6 font-medium max-sm:order-last max-sm:w-full max-sm:justify-between max-sm:gap-0" aria-label="Footer">
                <Link v-for="l in links" :key="l.href" :href="l.href" class="inline-flex min-h-11 items-center underline-offset-4 hover:underline">{{
                    l.label
                }}</Link>
            </nav>
            <span v-if="page.props.appVersion" class="text-muted-foreground">v{{ page.props.appVersion }}</span>
            <ThemeSwitch />
        </div>
    </footer>
</template>
