<script setup lang="ts">
// Every page outside the signed-in app: the home page's colours, big type, raised buttons and day/night switch
import ThemeSwitch from '@/Components/ui/ThemeSwitch.vue';
import '@fontsource-variable/mona-sans/wdth.css';

// The home page only: small leaves inside the large one, and the floating day/night switch.
// Elsewhere the switch sits in the header or footer, so it never covers text.
defineProps<{ home?: boolean }>();
</script>

<template>
    <div class="app-bg home relative min-h-dvh overflow-x-clip">
        <!-- One large leaf, the shape from the logo -->
        <div class="hero-field" :class="{ leaves: home }" aria-hidden="true"></div>
        <slot />
        <!-- Day and night, always within thumb's reach -->
        <div v-if="home" class="theme-dock" role="region" aria-label="Day or night"><ThemeSwitch /></div>
    </div>
</template>
