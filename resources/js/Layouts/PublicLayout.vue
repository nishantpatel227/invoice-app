<script setup lang="ts">
// Every page outside the signed-in app: the home page's colours, big type, raised buttons and day/night switch
import ThemeSwitch from '@/Components/ui/ThemeSwitch.vue';
import '@fontsource-variable/mona-sans/wdth.css';

// The home page only: small leaves inside the large one, and the floating day/night switch.
// Elsewhere the switch sits in the header or footer, so it never covers text.
defineProps<{ home?: boolean }>();

// The buttons' second colour spreads from where the pointer comes in or presses
function aimButton(event: PointerEvent) {
    const button = (event.target as HTMLElement).closest<HTMLElement>('.btn-duo');
    if (!button || button.contains(event.relatedTarget as Node | null)) return;
    const box = button.getBoundingClientRect();
    button.style.setProperty('--x', `${event.clientX - box.left}px`);
    button.style.setProperty('--y', `${event.clientY - box.top}px`);
}
</script>

<template>
    <div class="app-bg home relative min-h-dvh overflow-x-clip" @pointerover="aimButton" @pointerout="aimButton" @pointerdown="aimButton">
        <!-- One large leaf, the shape from the logo -->
        <div class="hero-field" :class="{ leaves: home }" aria-hidden="true"></div>
        <slot />
        <!-- Day and night, always within thumb's reach -->
        <div v-if="home" class="theme-dock"><ThemeSwitch /></div>
    </div>
</template>
