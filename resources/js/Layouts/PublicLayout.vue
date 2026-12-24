<script setup lang="ts">
// Every page outside the signed-in app: the home page's colours, big type and raised buttons
import '@fontsource-variable/mona-sans/wdth.css';

// The home page only: small leaves inside the large one. The day/night switch is in the footer on every public page,
// so it never floats over the invoice (#100).
defineProps<{ home?: boolean }>();
</script>

<template>
    <div class="app-bg home relative min-h-dvh overflow-x-clip">
        <!-- One large leaf, the shape from the logo -->
        <div class="hero-field" :class="{ leaves: home }" aria-hidden="true"></div>
        <slot />
    </div>
</template>
