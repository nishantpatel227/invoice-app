<script setup lang="ts">
import { computed } from 'vue';
import { Moon, Sun } from 'lucide-vue-next';
import { useTheme } from '@/lib/theme';

const { mode, pref, saved, set } = useTheme();
const night = computed(() => mode.value === 'dark');
// Says whether it's following the device or a choice, and where that choice is kept
const status = computed(() => {
    const now = night.value ? 'night' : 'day';
    if (pref.value === 'system') return `Following your device (${now})`;
    return `${night.value ? 'Night' : 'Day'} (${saved.value ? 'saved to your account' : 'for this visit'})`;
});
</script>

<template>
    <button
        type="button"
        role="switch"
        class="day-night"
        :aria-checked="night"
        aria-label="Night mode"
        :aria-description="status"
        :title="`${status}. Switch to ${night ? 'day' : 'night'}.`"
        data-test="theme-switch"
        @click="set(night ? 'light' : 'dark')"
    >
        <span><component :is="night ? Moon : Sun" class="ic" aria-hidden="true" /></span>
    </button>
</template>
