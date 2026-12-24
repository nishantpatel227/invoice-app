<script setup lang="ts">
// The app's dashboard, live: it fills in, a reminder goes out, the late invoice is paid and the numbers move. Plays once.
// Keep its tiles and chart looking like Pages/Dashboard.vue.
import CountUp from '@/Components/ui/CountUp.vue';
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
    { label: 'Outstanding', icon: Clock, value: total('outstanding'), sub: 'Not paid yet' },
    {
        label: 'Overdue',
        icon: CircleAlert,
        value: paid.value ? 0 : LATE,
        sub: paid.value ? 'Nothing overdue' : '1 invoice right now',
        late: !paid.value,
    },
    { label: 'Issued', icon: FileText, value: 24, sub: 'Last 6 months', count: true },
]);
const height = (amount: number) => (seen.value ? `${amount / 100}%` : '0%');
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
            <div v-for="t in tiles" :key="t.label" class="tile" :class="{ late: t.late }">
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
            <div class="bars">
                <div v-for="(m, i) in months" :key="m.label" :style="{ '--i': i }">
                    <span class="owed" :style="{ height: height(m.outstanding) }"></span>
                    <span :style="{ height: height(m.collected) }"></span>
                </div>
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
    --bar: linear-gradient(var(--bar-top), var(--bar-end));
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
    width: 10px;
    height: 10px;
    margin-right: 5px;
    border-radius: 3px;
    background: var(--bar);
}
.key i.owed {
    margin-left: 12px;
}
.chart .owed {
    background: var(--accent);
}
.bars,
.labels {
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    justify-items: center;
}
.bars {
    height: 120px;
    margin-top: 14px;
}
.bars div {
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
    gap: 2px;
    width: 58%;
    max-width: 44px;
    height: 100%;
}
.bars span {
    border-radius: 4px;
    background: var(--bar);
}
.labels {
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
    .bars span {
        transition: height var(--dur-long) var(--ease-out) calc(var(--i) * 70ms);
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
