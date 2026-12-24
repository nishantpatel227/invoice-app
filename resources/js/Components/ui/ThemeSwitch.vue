<script setup lang="ts">
import { computed } from 'vue';
import { Moon, Sun } from 'lucide-vue-next';
import { useTheme } from '@/lib/theme';

const { mode, set } = useTheme();
const night = computed(() => mode.value === 'dark');
</script>

<template>
    <button
        type="button"
        role="switch"
        class="day-night"
        :aria-checked="night"
        aria-label="Night mode"
        :title="night ? 'Switch to day' : 'Switch to night'"
        data-test="theme-switch"
        @click="set(night ? 'light' : 'dark')"
    >
        <span><component :is="night ? Moon : Sun" class="ic" aria-hidden="true" /></span>
    </button>
</template>
