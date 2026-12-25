<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { formatShort, formatWhole } from '@/lib/money';
import type { ChartBucket } from '@/types/dashboard';

// Collected (the third colour, money in) stacked under outstanding (accent), one bar per bucket.
const props = defineProps<{ data: ChartBucket[]; currency?: string }>();

interface Bar extends ChartBucket {
    i: number;
    x: number;
    bw: number;
    yc: number;
    yo: number;
    base: number;
    showLabel: boolean;
}

const fig = ref<HTMLElement | null>(null);
const width = ref(0);
const height = 256;
const hover = ref<Bar | null>(null);
const tip = ref({ x: 0, y: 0 });
const reduce = typeof window !== 'undefined' && matchMedia('(prefers-reduced-motion: reduce)').matches;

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
    const m = Math.max(0, ...props.data.map((d) => d.collected + d.outstanding));
    return m ? m * 1.12 : 1000;
});
const step = computed(() => {
    const raw = max.value / 4;
    const mag = 10 ** Math.floor(Math.log10(raw));
    return [1, 2, 2.5, 5, 10].map((m) => m * mag).find((s) => s >= raw) ?? raw;
});
const y = (v: number) => T + (height - T - B) * (1 - v / max.value);
const ticks = computed(() => {
    const out: number[] = [];
    for (let v = 0; v <= max.value; v += step.value) out.push(v);
    return out;
});
const bars = computed(() => {
    const n = props.data.length || 1;
    const slot = (width.value - L - R) / n;
    const bw = Math.max(4, Math.min(42, slot * 0.56));
    return props.data.map((d, i): Bar => {
        const x = L + slot * i + (slot - bw) / 2;
        const yc = y(d.collected),
            yo = y(d.collected + d.outstanding),
            base = y(0);
        return { ...d, i, x, bw, yc, yo, base, showLabel: width.value > 520 || n <= 6 || i % 2 === 0 };
    });
});

function move(e: MouseEvent, bar: Bar) {
    if (!fig.value) return;
    const r = fig.value.getBoundingClientRect();
    hover.value = bar;
    tip.value = { x: Math.min(Math.max(4, e.clientX - r.left + 12), r.width - 180), y: Math.max(0, e.clientY - r.top - 84) };
}
</script>

<template>
    <div ref="fig" class="relative h-64" @mouseleave="hover = null">
        <svg
            v-if="width"
            class="absolute inset-0 h-full w-full"
            :viewBox="`0 0 ${width} ${height}`"
            role="img"
            aria-label="Collected and outstanding by period"
        >
            <defs>
                <linearGradient id="collected-bar" x1="0" y1="0" x2="0" y2="1">
                    <stop stop-color="var(--highlight)" />
                    <stop offset="1" stop-color="var(--highlight-bar-end)" />
                </linearGradient>
            </defs>
            <g v-for="v in ticks" :key="v">
                <line :x1="L" :x2="width - R" :y1="y(v)" :y2="y(v)" stroke="var(--border)" />
                <text :x="L - 8" :y="y(v) + 4" text-anchor="end" font-size="11" fill="var(--muted-foreground)">{{ formatShort(v, currency) }}</text>
            </g>
            <template v-for="b in bars" :key="b.label + b.i">
                <g
                    :style="{
                        transformOrigin: `${b.x + b.bw / 2}px ${b.base}px`,
                        animation: reduce ? 'none' : `grow var(--dur-long) var(--ease-out) ${0.25 + b.i * 0.05}s both`,
                    }"
                    @mousemove="move($event, b)"
                >
                    <rect :x="b.x - 4" :y="T" :width="b.bw + 8" :height="b.base - T" fill="transparent" />
                    <rect v-if="b.collected" :x="b.x" :y="b.yc" :width="b.bw" :height="b.base - b.yc" rx="4" fill="url(#collected-bar)" />
                    <rect
                        v-if="b.outstanding"
                        :x="b.x"
                        :y="b.yo"
                        :width="b.bw"
                        :height="Math.max(0, b.yc - b.yo - (b.collected ? 2 : 0))"
                        rx="4"
                        fill="var(--accent)"
                        stroke="var(--accent-edge)"
                    />
                </g>
                <text v-if="b.showLabel" :x="b.x + b.bw / 2" :y="height - 8" text-anchor="middle" font-size="11" fill="var(--muted-foreground)">
                    {{ b.label }}
                </text>
            </template>
        </svg>
        <div
            v-if="hover"
            class="pointer-events-none absolute z-sticky w-44 rounded-md bg-menu px-3 py-2 text-xs"
            :style="{ left: tip.x + 'px', top: tip.y + 'px', boxShadow: 'var(--shadow-md)' }"
        >
            <div class="mb-1 font-semibold">{{ hover.label }}</div>
            <div class="flex justify-between gap-6">
                <span class="text-muted-foreground">Collected</span><span class="num font-medium">{{ formatWhole(hover.collected, currency) }}</span>
            </div>
            <div class="flex justify-between gap-6">
                <span class="text-muted-foreground">Outstanding</span
                ><span class="num font-medium">{{ formatWhole(hover.outstanding, currency) }}</span>
            </div>
        </div>
        <!-- Screen readers get the numbers as a table -->
        <table class="sr-only">
            <caption>
                Collected and outstanding
            </caption>
            <tr>
                <th>Period</th>
                <th>Collected</th>
                <th>Outstanding</th>
            </tr>
            <tr v-for="d in data" :key="d.label">
                <td>{{ d.label }}</td>
                <td>{{ formatWhole(d.collected, currency) }}</td>
                <td>{{ formatWhole(d.outstanding, currency) }}</td>
            </tr>
        </table>
    </div>
</template>
