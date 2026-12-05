<script setup>
import { onMounted, ref, watch } from 'vue';

// Numbers count up on load (skipped when the user prefers reduced motion).
const props = defineProps({
    value: { type: Number, default: 0 },
    format: { type: Function, default: (n) => Math.round(n).toLocaleString('en-CA') },
    delay: { type: Number, default: 0 },
});
const shown = ref(props.format(0));

function run(from, to) {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
        shown.value = props.format(to);
        return;
    }
    const t0 = performance.now() + props.delay;
    const dur = 700;
    const step = (t) => {
        const k = Math.min(Math.max((t - t0) / dur, 0), 1);
        const e = 1 - (1 - k) ** 3;
        shown.value = props.format(from + (to - from) * e);
        if (k < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
}

onMounted(() => run(0, props.value));
watch(() => props.value, (to, from) => run(from ?? 0, to));
</script>

<template>
    <span>{{ shown }}</span>
</template>
