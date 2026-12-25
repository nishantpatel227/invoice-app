<script setup lang="ts">
// A number box with small up and down chevrons at its right edge (#155): taps on phones, arrow keys on computers
// (Shift steps by 10). Typing stays the main way in; the box is the 44px target, the chevrons are a shortcut beside it.
// The box keeps its own attributes (aria-label, placeholder, required…); the look comes from the editor's paper.css.
import { ChevronDown, ChevronUp } from 'lucide-vue-next';

defineOptions({ inheritAttrs: false });

const props = withDefaults(defineProps<{ step?: number; min?: number; max?: number; label: string }>(), {
    step: 1,
    min: 0,
    max: 1_000_000,
});
const model = defineModel<number | string | null>();

const value = () => {
    const n = parseFloat(String(model.value ?? '').replace(/,/g, ''));
    return Number.isFinite(n) ? n : null;
};
// Two decimals at most, so 0.1 + 0.2 shows 0.3; numbers typed with more keep them until stepped
const tidy = (n: number) => Math.round(n * 100) / 100;

function bump(direction: 1 | -1, by = props.step) {
    const now = value();
    const next = now === null ? (direction > 0 ? Math.max(props.min, by) : props.min) : now + direction * by;
    const clamped = tidy(Math.min(props.max, Math.max(props.min, next)));
    if (clamped !== now) model.value = typeof model.value === 'number' ? clamped : String(clamped);
}

function onKey(e: KeyboardEvent) {
    if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;
    e.preventDefault();
    bump(e.key === 'ArrowUp' ? 1 : -1, e.shiftKey ? props.step * 10 : props.step);
}
</script>

<template>
    <div class="step" :class="$attrs.class">
        <input
            v-bind="{ ...$attrs, class: undefined }"
            v-model="model"
            inputmode="decimal"
            autocomplete="off"
            class="num"
            role="spinbutton"
            :aria-valuenow="value() ?? undefined"
            :aria-valuemin="min"
            :aria-valuemax="max"
            @keydown="onKey"
        />
        <span class="spin">
            <button type="button" tabindex="-1" data-nudge :aria-label="`Increase ${label}`" :disabled="(value() ?? 0) >= max" @click="bump(1)">
                <ChevronUp class="ic-sm" />
            </button>
            <button type="button" tabindex="-1" data-nudge :aria-label="`Decrease ${label}`" :disabled="(value() ?? min) <= min" @click="bump(-1)">
                <ChevronDown class="ic-sm" />
            </button>
        </span>
    </div>
</template>
