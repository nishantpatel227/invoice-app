<script setup lang="ts">
// Privacy and Terms on sign-in, client and signed-in pages; the app version only for people signed in (#115)
import { Link, usePage } from '@inertiajs/vue3';
import { pricing, privacy, terms } from '@/routes';

withDefaults(defineProps<{ onBrand?: boolean; center?: boolean }>(), { onBrand: false, center: false });

const page = usePage();
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs"
        :class="[onBrand ? 'text-white/70' : 'text-muted-foreground', center && 'justify-center']"
    >
        <Link :href="pricing().url" class="hover:underline" :class="onBrand ? 'hover:text-white' : 'hover:text-foreground'">Pricing</Link>
        <Link :href="privacy().url" class="hover:underline" :class="onBrand ? 'hover:text-white' : 'hover:text-foreground'">Privacy</Link>
        <Link :href="terms().url" class="hover:underline" :class="onBrand ? 'hover:text-white' : 'hover:text-foreground'">Terms</Link>
        <span v-if="page.props.appVersion && page.props.auth?.user">InvoLeaf v{{ page.props.appVersion }}</span>
    </div>
</template>
