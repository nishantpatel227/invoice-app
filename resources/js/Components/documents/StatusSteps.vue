<script setup lang="ts">
// Where an invoice or estimate is: sent, viewed, then paid or answered
import type { Component } from 'vue';
import { formatDate } from '@/lib/dates';

// at: when it happened, if known; done alone is enough
defineProps<{ steps: { label: string; icon: Component; done: boolean; at?: string | null }[] }>();
</script>

<template>
    <ol class="steps3" data-test="status-steps">
        <li v-for="s in steps" :key="s.label" :class="{ ok: s.done }">
            <i><component :is="s.icon" aria-hidden="true" /></i><b>{{ s.label }}</b
            ><span>{{ !s.done ? 'Not yet' : s.at ? formatDate(s.at.slice(0, 10)) : 'Yes' }}</span>
        </li>
    </ol>
</template>
