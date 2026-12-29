<script setup lang="ts">
// The shape of a number over the period, along the bottom of its card. Decoration: the chart below has the amounts.
import { smoothLine } from '@/lib/line';
import { computed, useId } from 'vue';

const props = defineProps<{ values: number[] }>();
const id = useId();
const line = computed(() => {
    const max = Math.max(...props.values);
    if (props.values.length < 2 || max <= 0) return '';
    return smoothLine(props.values.map((v, i) => ({ x: (i / (props.values.length - 1)) * 100, y: 36 - (v / max) * 32 })));
});
</script>

<template>
    <svg class="spark" viewBox="0 0 100 40" preserveAspectRatio="none" aria-hidden="true">
        <template v-if="line">
            <defs>
                <linearGradient :id="id" x1="0" y1="0" x2="0" y2="1">
                    <stop stop-color="currentColor" stop-opacity="0.35" />
                    <stop offset="1" stop-color="currentColor" stop-opacity="0" />
                </linearGradient>
            </defs>
            <path :d="`${line}L100,40L0,40Z`" :fill="`url(#${id})`" />
            <path :d="line" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke" />
        </template>
    </svg>
</template>

<style scoped>
.spark {
    display: block;
    width: 100%;
    height: 100%;
}
@media (prefers-reduced-motion: no-preference) {
    .spark path {
        animation: appear var(--dur-slow) var(--ease-out) both;
    }
}
@keyframes appear {
    from {
        opacity: 0;
    }
}
</style>
