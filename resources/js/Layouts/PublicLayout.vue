<script setup lang="ts">
// Every page outside the signed-in app: the home page's colours, big type and raised buttons

// The home page only: small leaves inside the large one. The day/night switch is in the footer on every public page,
// so it never floats over the invoice (#100).
// client: an invoice, estimate or client page, where the leaf is lighter so the invoice is what you see.
defineProps<{ home?: boolean; client?: boolean }>();
</script>

<template>
    <div class="app-bg home relative min-h-dvh overflow-x-clip" :class="{ 'client-page': client }">
        <!-- One large leaf, the shape from the logo -->
        <div class="hero-field" :class="{ leaves: home }" aria-hidden="true"></div>
        <slot />
    </div>
</template>

<style scoped>
/* A short page still fills the screen: the footer sits at the bottom edge, never halfway up with a gap under it */
:slotted(footer) {
    position: sticky;
    top: 100dvh;
}
</style>
