<script setup lang="ts">
import { computed } from 'vue';
import { initials } from '@/lib/utils';

const props = defineProps({ name: { type: String, default: '' }, size: { type: String, default: 'h-8 w-8 text-sm' } });
const text = computed(() => initials(props.name).slice(0, 1));
</script>

<template>
    <span
        class="grid shrink-0 place-items-center rounded-full font-semibold"
        :class="size"
        style="color: var(--button-foreground); background: var(--button)"
        aria-hidden="true"
        >{{ text }}</span
    >
</template>
