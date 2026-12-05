<script setup lang="ts">
import { statusLabels } from '@/lib/status';

defineProps({ status: { type: String, default: 'draft' } });
</script>

<template>
    <span class="badge" :class="`b-${status}`">{{ statusLabels[status] ?? status }}</span>
</template>
