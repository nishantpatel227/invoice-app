<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { smoothLine, started } from '@/lib/line';
import { formatShort, formatWhole } from '@/lib/money';

// Money collected and what it's compared with, as two lines over soft gradients, one point per week or month. Both start
// from zero. On the dashboard (outstanding) and in Reports (invoiced).
interface Row {
    label: string;
    upcoming: boolean;
    collected: number;
    other: number;
    /** The invoices behind this point; opened with a click (a tap shows the amounts) */
    href?: string;
}
const props = defineProps<{ data: Row[]; other: string; currency?: string }>();

const fig = ref<HTMLElement | null>(null);
const width = ref(0);
const height = 256;
const hover = ref<number | null>(null);

let ro: ResizeObserver | undefined;
onMounted(() => {
    ro = new ResizeObserver(([e]) => (width.value = e.contentRect.width));
    if (fig.value) ro.observe(fig.value);
});
onUnmounted(() => ro?.disconnect());

const L = 48,
    R = 8,
    T = 10,
    B = 26;
const max = computed(() => {
    const m = Math.max(0, ...props.data.flatMap((d) => [d.collected, d.other]));
    return m ? m * 1.12 : 1000;
});
const step = computed(() => {
    const raw = max.value / 4;
    const mag = 10 ** Math.floor(Math.log10(raw));
    return [1, 2, 2.5, 5, 10].map((m) => m * mag).find((s) => s >= raw) ?? raw;
});
const y = (v: number) => T + (height - T - B) * (1 - v / max.value);
const slot = computed(() => (width.value - L - R) / (props.data.length || 1));
const x = (i: number) => L + slot.value * (i + 0.5);
const ticks = computed(() => {
    const out: number[] = [];
    for (let v = 0; v <= max.value; v += step.value) out.push(v);
    return out;
});
// Every label where they fit, otherwise every second, third…
const labelEvery = computed(() => Math.max(1, Math.ceil(44 / slot.value)));

const drawn = computed(() => started(props.data));
// Collected last, so the money collected is on top where they cross
const series = computed(() =>
    (['other', 'collected'] as const).map((key) => {
        const points = drawn.value.map((d, i) => ({ x: x(i), y: y(d[key]) }));
        const line = smoothLine(points);
        const last = points.at(-1);
        return {
            key,
            points,
            line,
            last,
            area: points.length > 1 ? `${line}L${last!.x},${y(0)}L${points[0].x},${y(0)}Z` : '',
            color: key === 'collected' ? 'var(--line-in)' : 'var(--line-soft)',
        };
    }),
);

const current = computed(() => (hover.value === null ? null : (drawn.value[hover.value] ?? null)));
// Beside the guide line, on the side with room. On a phone neither side may have it: then clear of the higher point.
const tip = computed(() => {
    const at = x(hover.value ?? 0);
    const left = at + 188 <= width.value ? at + 12 : Math.max(0, at - 188);
    const covers = left < at && left + 176 > at - 8;
    const highest = current.value ? y(Math.max(current.value.collected, current.value.other)) : 0;
    return { left: left + 'px', top: covers && highest < 96 ? '128px' : '8px' };
});
function move(e: PointerEvent) {
    if (!fig.value || !drawn.value.length) return;
    const at = Math.floor((e.clientX - fig.value.getBoundingClientRect().left - L) / slot.value);
    hover.value = Math.min(Math.max(at, 0), drawn.value.length - 1);
}
function open(e: MouseEvent) {
    const touch = 'pointerType' in e && e.pointerType !== 'mouse';
    if (!touch && current.value?.href) router.visit(current.value.href);
}
</script>

<template>
    <div
        ref="fig"
        class="relative h-64"
        data-test="money-chart"
        @pointerdown="move"
        @pointermove="move"
        @pointerleave="hover = null"
        @click="open"
        :class="current?.href && 'cursor-pointer'"
    >
        <svg
            v-if="width"
            class="absolute inset-0 h-full w-full"
            :viewBox="`0 0 ${width} ${height}`"
            role="img"
            :aria-label="`Collected and ${other.toLowerCase()} by period`"
        >
            <defs>
                <linearGradient v-for="s in series" :id="`fill-${s.key}`" :key="s.key" x1="0" y1="0" x2="0" y2="1">
                    <stop :stop-color="s.color" stop-opacity="0.45" />
                    <stop offset="1" :stop-color="s.color" stop-opacity="0" />
                </linearGradient>
            </defs>
            <g v-for="v in ticks" :key="v">
                <line :x1="L" :x2="width - R" :y1="y(v)" :y2="y(v)" stroke="var(--border)" />
                <text :x="L - 8" :y="y(v) + 4" text-anchor="end" font-size="12" fill="var(--muted-foreground)">{{ formatShort(v, currency) }}</text>
            </g>
            <template v-for="(d, i) in data" :key="d.label + i">
                <text v-if="i % labelEvery === 0" :x="x(i)" :y="height - 8" text-anchor="middle" font-size="12" fill="var(--muted-foreground)">
                    {{ d.label }}
                </text>
            </template>
            <line v-if="current" :x1="x(hover!)" :x2="x(hover!)" :y1="T" :y2="y(0)" stroke="var(--muted-foreground)" stroke-opacity="0.5" />
            <path v-for="s in series" :key="`a-${s.key}`" class="area" :d="s.area" :fill="`url(#fill-${s.key})`" />
            <g v-for="s in series" :key="s.key">
                <path class="line" :d="s.line" pathLength="1" fill="none" :stroke="s.color" stroke-width="3" stroke-linecap="round" />
                <circle
                    v-if="s.last"
                    class="dot"
                    :cx="s.points[hover ?? s.points.length - 1]?.x"
                    :cy="s.points[hover ?? s.points.length - 1]?.y"
                    r="5"
                    :fill="s.color"
                    stroke="var(--card)"
                    stroke-width="2"
                />
            </g>
        </svg>
        <div
            v-if="current"
            class="pointer-events-none absolute z-sticky w-44 rounded-md bg-menu px-3 py-2 text-xs"
            :style="{ ...tip, boxShadow: 'var(--shadow-md)' }"
            data-test="chart-tip"
        >
            <div class="mb-1 font-semibold">{{ current.label }}</div>
            <div class="flex items-center gap-2">
                <i class="h-0.5 w-3 rounded-full" style="background: var(--line-in)"></i><span class="text-muted-foreground">Collected</span
                ><span class="num ml-auto font-medium">{{ formatWhole(current.collected, currency) }}</span>
            </div>
            <div class="flex items-center gap-2">
                <i class="h-0.5 w-3 rounded-full" style="background: var(--line-soft)"></i><span class="text-muted-foreground">{{ other }}</span
                ><span class="num ml-auto font-medium">{{ formatWhole(current.other, currency) }}</span>
            </div>
        </div>
        <!-- Screen readers get the numbers as a table -->
        <table class="sr-only">
            <caption>
                Collected and
                {{
                    other.toLowerCase()
                }}
            </caption>
            <tr>
                <th>Period</th>
                <th>Collected</th>
                <th>{{ other }}</th>
            </tr>
            <tr v-for="d in drawn" :key="d.label">
                <td>{{ d.label }}</td>
                <td>{{ formatWhole(d.collected, currency) }}</td>
                <td>{{ formatWhole(d.other, currency) }}</td>
            </tr>
        </table>
    </div>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .line {
        stroke-dasharray: 1;
        animation: draw var(--dur-long) var(--ease-out) var(--dur-base) both;
    }
    .area,
    .dot {
        animation: appear var(--dur-slow) var(--ease-out) var(--dur-long) both;
    }
}
@keyframes draw {
    from {
        stroke-dashoffset: 1;
    }
    to {
        stroke-dashoffset: 0;
    }
}
@keyframes appear {
    from {
        opacity: 0;
    }
}
</style>
