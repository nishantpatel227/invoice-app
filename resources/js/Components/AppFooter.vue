<script setup lang="ts">
// Privacy and Terms on sign-in, client and signed-in pages; the app version only for people signed in (#115).
// The day/night switch lives here (#127): on every page with this footer, or from tablet up in the app, where phones
// have it in the Me sheet instead.
import ThemeSwitch from '@/Components/ui/ThemeSwitch.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { pricing, privacy, terms } from '@/routes';

withDefaults(defineProps<{ showPricing?: boolean; onBrand?: boolean; center?: boolean; theme?: 'always' | 'tablet' }>(), {
    showPricing: true,
    onBrand: false,
    center: false,
    theme: 'always',
});

const page = usePage();
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs"
        :class="[onBrand ? 'text-white/70' : 'text-muted-foreground', center && 'justify-center']"
    >
        <Link v-if="showPricing" :href="pricing().url" class="tap hover:underline" :class="onBrand ? 'hover:text-white' : 'hover:text-foreground'"
            >Pricing</Link
        >
        <Link :href="privacy().url" class="tap hover:underline" :class="onBrand ? 'hover:text-white' : 'hover:text-foreground'">Privacy</Link>
        <Link :href="terms().url" class="tap hover:underline" :class="onBrand ? 'hover:text-white' : 'hover:text-foreground'">Terms</Link>
        <span v-if="page.props.appVersion && page.props.auth?.user">InvoLeaf v{{ page.props.appVersion }}</span>
        <ThemeSwitch :class="theme === 'tablet' && 'max-md:hidden'" />
    </div>
</template>
