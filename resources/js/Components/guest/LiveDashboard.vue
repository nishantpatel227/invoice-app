<script setup lang="ts">
// The app's dashboard, live: it fills in, a reminder goes out, the late invoice is paid and the numbers move. Plays once.
// Keep its tiles and chart looking like Pages/Dashboard.vue.
import CountUp from '@/Components/ui/CountUp.vue';
import { smoothLine } from '@/lib/line';
import { formatWhole } from '@/lib/money';
import { useSeen } from '@/lib/useSeen';
import { BellRing, CircleAlert, CircleCheck, Clock, FileText, Wallet } from 'lucide-vue-next';
import { computed, onUnmounted, ref, watch } from 'vue';

const root = ref<HTMLElement | null>(null);
const seen = useSeen(root, 0.5);
const reminded = ref(false);
const paid = ref(false);
const timers: number[] = [];
watch(seen, () => {
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    timers.push(window.setTimeout(() => (reminded.value = true), still ? 0 : 1600));
    timers.push(window.setTimeout(() => (paid.value = true), still ? 0 : 3400));
});
onUnmounted(() => timers.forEach(clearTimeout));

const LATE = 3150;
const months = computed(() =>
    [4200, 6100, 5400, 8300, 7200, 5000].map((collected, i, all) => {
        const last = i === all.length - 1;
        return {
            label: ['Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][i],
            collected: collected + (last && paid.value ? LATE : 0),
            outstanding: last ? 1240 + (paid.value ? 0 : LATE) : 0,
        };
    }),
);
const total = (key: 'collected' | 'outstanding') => months.value.reduce((sum, m) => sum + m[key], 0);
const tiles = computed(() => [
    { label: 'Collected', icon: Wallet, value: total('collected'), sub: 'Last 6 months' },
    { label: 'Outstanding', icon: Clock, value: total('outstanding'), sub: 'Not paid yet', tint: 'tint-owed' },
    {
        label: 'Overdue',
        icon: CircleAlert,
        value: paid.value ? 0 : LATE,
        sub: paid.value ? 'Nothing overdue' : '1 invoice right now',
        late: !paid.value,
        tint: paid.value ? 'tint-count' : 'tint-late',
    },
    { label: 'Issued', icon: FileText, value: 24, sub: 'Last 6 months', count: true, tint: 'tint-count' },
]);
// Drawn in a 600 × 100 box that stretches to the card, one column of 100 per month, $10,000 at the top
const lines = computed(() =>
    (['outstanding', 'collected'] as const).map((key) => {
        const points = months.value.map((m, i) => ({ x: i * 100 + 50, y: 100 - m[key] / 100 }));
        const line = smoothLine(points);
        return { key, line, area: `${line}L550,100L50,100Z`, last: points[5].y };
    }),
);
</script>

<template>
    <div
        ref="root"
        class="dash"
        role="img"
        aria-label="The InvoLeaf dashboard: a reminder goes out for a late invoice, the client pays, and the totals update."
    >
        <div class="title">Dashboard</div>
        <div class="tiles">
            <div v-for="t in tiles" :key="t.label" class="tile" :class="[t.tint, { late: t.late }]">
                <span class="between">{{ t.label }}<component :is="t.icon" class="icon" /></span>
                <CountUp class="sum" :value="seen ? t.value : 0" :format="t.count ? undefined : formatWhole" />
                <span class="sub">{{ t.sub }}</span>
            </div>
        </div>
        <div class="chart">
            <div class="between">
                <b>Money in</b>
                <span class="key"><i></i>Collected<i class="owed"></i>Outstanding</span>
            </div>
            <div class="lines" :class="{ on: seen }">
                <svg viewBox="0 0 600 100" preserveAspectRatio="none">
                    <defs>
                        <linearGradient v-for="l in lines" :id="`live-${l.key}`" :key="l.key" x1="0" y1="0" x2="0" y2="1">
                            <stop class="ink" :class="l.key" stop-opacity="0.32" />
                            <stop class="ink" :class="l.key" offset="1" stop-opacity="0" />
                        </linearGradient>
                    </defs>
                    <path v-for="l in lines" :key="`a-${l.key}`" :d="l.area" :fill="`url(#live-${l.key})`" />
                    <path v-for="l in lines" :key="l.key" class="line" :class="l.key" :d="l.line" />
                </svg>
                <i v-for="l in lines" :key="l.key" class="dot" :class="l.key" :style="{ top: l.last + '%' }"></i>
            </div>
            <div class="labels">
                <span v-for="m in months" :key="m.label">{{ m.label }}</span>
            </div>
        </div>
        <div class="toast" :class="{ out: reminded }">
            <Transition name="swap" mode="out-in">
                <span v-if="paid" key="paid"><CircleCheck class="icon" />Paid online: $3,150</span>
                <span v-else key="reminder"><BellRing class="icon" />Reminder sent for you</span>
            </Transition>
        </div>
    </div>
</template>

<style scoped>
.dash {
    --text: var(--pill-foreground);
    --quiet: var(--draft-fg);
    --late: var(--overdue-fg);
    container-type: inline-size;
    padding: 18px 14px 0;
    border-radius: 24px;
    background: var(--page);
    box-shadow: var(--shadow-lg);
    color: var(--quiet);
    font-size: 14px;
    font-variant-numeric: tabular-nums;
}
.title {
    padding-left: 4px;
    color: var(--text);
    font-size: 20px;
    font-weight: 600;
}
.tiles {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
    margin-top: 12px;
}
.tile,
.chart {
    padding: 14px 12px;
    border-radius: 14px;
    background: var(--card);
}
.tile:not(:first-child) {
    background: linear-gradient(to top right, var(--card) 10%, var(--tint)) var(--card);
    box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--tint-edge) 45%, transparent);
}
/* The blue section around it turns the app's soft blue white, so mix it here */
.tile.tint-count {
    --tint: color-mix(in srgb, var(--line-in) 10%, var(--card));
    --tint-edge: var(--line-in);
}
.tile:first-child {
    --text: white;
    background: var(--navy);
    color: var(--on-navy-text);
}
[data-theme='dark'] .tile:first-child {
    --text: var(--navy);
    background: var(--band-light);
    color: var(--band-light-text);
}
.between {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 2px 6px;
}
.icon {
    flex: none;
    width: 18px;
    height: 18px;
}
.sum {
    display: block;
    color: var(--text);
    font-size: 24px;
    font-weight: 600;
    letter-spacing: -0.02em;
    line-height: 1.35;
    transition: color var(--dur-slow);
}
.late :is(.sum, .icon) {
    color: var(--late);
}
.sub {
    display: block;
    font-size: 12px;
    white-space: nowrap;
}
.chart {
    margin-top: 10px;
}
.chart b {
    color: var(--text);
    font-size: 16px;
    font-weight: 600;
}
.key {
    display: flex;
    align-items: center;
    font-size: 12px;
}
.key i {
    width: 14px;
    height: 3px;
    margin-right: 5px;
    border-radius: 3px;
    background: var(--line-in);
}
.key i.owed {
    margin-left: 12px;
    background: var(--line-soft);
}
.lines {
    --ink: var(--line-in);
    position: relative;
    height: 120px;
    margin-top: 14px;
}
.lines .outstanding {
    --ink: var(--line-soft);
}
.lines svg {
    display: block;
    width: 100%;
    height: 100%;
    overflow: visible;
}
.ink {
    stop-color: var(--ink);
}
.line {
    fill: none;
    stroke: var(--ink);
    stroke-width: 2.5px;
    stroke-linecap: round;
    vector-effect: non-scaling-stroke;
}
/* On the last month: 5.5 of 6 columns across */
.dot {
    position: absolute;
    left: 91.667%;
    width: 12px;
    height: 12px;
    border: 2px solid var(--card);
    border-radius: 999px;
    background: var(--ink);
    transform: translate(-50%, -50%);
}
.labels {
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    justify-items: center;
    margin-top: 6px;
    font-size: 12px;
}
@media (max-width: 23.99rem) {
    .tile .between {
        font-size: 13px;
    }
    .tile .icon {
        width: 16px;
        height: 16px;
    }
    .chart .between {
        flex-wrap: wrap;
    }
}
/* Hangs off the bottom, like the PDF tag above */
.toast {
    display: flex;
    justify-content: flex-end;
    margin: 0 4px;
    transform: translateY(50%);
}
.toast > span {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 18px;
    border-radius: 999px;
    background: var(--ice);
    box-shadow: var(--shadow-button-up);
    color: var(--navy);
    font-size: 15px;
    font-weight: 600;
    white-space: nowrap;
}
[data-theme='dark'] .toast > span {
    background: white;
}
@media (min-width: 40rem) {
    .dash {
        padding: 24px 24px 0;
        font-size: 15px;
    }
    .title {
        font-size: 24px;
    }
    .tiles,
    .chart {
        margin-top: 14px;
    }
    .tiles {
        gap: 14px;
    }
    .tile,
    .chart {
        padding: 16px 20px;
    }
    .sum {
        font-size: 30px;
    }
    .toast {
        margin-right: 20px;
    }
}
/* One row, as in the app */
@container (min-width: 34rem) {
    .tiles {
        grid-template-columns: repeat(4, 1fr);
        gap: 10px;
    }
    .tile {
        padding: 14px;
        font-size: 14px;
    }
    .sum {
        font-size: 26px;
    }
}
@media (prefers-reduced-motion: no-preference) {
    .lines {
        clip-path: inset(-10px 100% -10px 0);
        transition: clip-path var(--dur-long) var(--ease-out);
    }
    .lines.on {
        clip-path: inset(-10px 0 -10px 0);
    }
    .lines path {
        transition: d var(--dur-long) var(--ease-out);
    }
    .dot {
        transition: top var(--dur-long) var(--ease-out);
    }
    .toast {
        opacity: 0;
        transform: translateY(20%) scale(0.92);
        transition:
            opacity var(--dur-slow),
            transform var(--dur-slow) var(--ease-out);
    }
    .toast.out {
        opacity: 1;
        transform: translateY(50%);
    }
    .swap-enter-active,
    .swap-leave-active {
        transition:
            transform var(--dur-base) var(--ease-out),
            opacity var(--dur-base);
    }
    .swap-enter-from,
    .swap-leave-to {
        opacity: 0;
        transform: scale(0.9);
    }
}
</style>
