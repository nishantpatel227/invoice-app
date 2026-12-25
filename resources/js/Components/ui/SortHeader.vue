<script setup lang="ts">
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-vue-next';

defineProps({ column: String, sort: String, dir: String, align: { type: String, default: 'left' } });
const emit = defineEmits(['sort']);
</script>

<template>
    <button
        type="button"
        class="inline-flex items-center gap-1 font-medium hover:text-foreground"
        :class="[align === 'right' ? 'flex-row-reverse' : '', sort === column ? 'text-foreground' : '']"
        @click="emit('sort', column)"
    >
        <slot />
        <ArrowUp v-if="sort === column && dir === 'asc'" class="ic-sm" />
        <ArrowDown v-else-if="sort === column" class="ic-sm" />
        <ArrowUpDown v-else class="ic-sm opacity-40" />
    </button>
</template>
