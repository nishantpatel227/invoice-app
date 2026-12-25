<script setup lang="ts">
// The signed-in footer's links and the app version (#115), now at the foot of the account menu and the Me sheet (#173)
import { Link, usePage } from '@inertiajs/vue3';
import { pricing, privacy, terms } from '@/routes';

const page = usePage();
</script>

<template>
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
        <Link :href="pricing().url" class="tap hover:text-foreground hover:underline">Pricing</Link>
        <Link :href="privacy().url" class="tap hover:text-foreground hover:underline">Privacy</Link>
        <Link :href="terms().url" class="tap hover:text-foreground hover:underline">Terms</Link>
        <span v-if="page.props.appVersion">InvoLeaf v{{ page.props.appVersion }}</span>
    </div>
</template>
