<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';

// Numbers count up on load (skipped when the user prefers reduced motion).
const props = withDefaults(defineProps<{ value?: number; format?: (n: number) => string; delay?: number }>(), {
    value: 0,
    format: (n: number) => Math.round(n).toLocaleString('en-CA'),
    delay: 0,
});
const shown = ref(props.format(0));

function run(from: number, to: number) {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
        shown.value = props.format(to);
        return;
    }
    const t0 = performance.now() + props.delay;
    const dur = 700;
    const step = (t: number) => {
        const k = Math.min(Math.max((t - t0) / dur, 0), 1);
        const e = 1 - (1 - k) ** 3;
        shown.value = props.format(from + (to - from) * e);
        if (k < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
}

onMounted(() => run(0, props.value));
watch(
    () => props.value,
    (to, from) => run(from ?? 0, to),
);
</script>

<template>
    <span>{{ shown }}</span>
</template>
