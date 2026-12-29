<script setup lang="ts">
// Everything invoiced in the period as a ring: paid, not due yet and overdue. Each part opens its invoices.
import { formatMoney, formatWhole } from '@/lib/money';
import invoicesRoutes from '@/routes/invoices';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{ amounts: { paid: number; due: number; overdue: number }; currency: string; range: { from: string; to: string } }>();

const total = computed(() => props.amounts.paid + props.amounts.due + props.amounts.overdue);
const parts = computed(() => {
    let start = 0;
    return [
        { key: 'paid', label: 'Paid', status: 'paid', value: props.amounts.paid, color: 'var(--line-in)' },
        { key: 'due', label: 'Not due yet', status: 'sent', value: props.amounts.due, color: 'var(--line-soft)' },
        { key: 'overdue', label: 'Overdue', status: 'overdue', value: props.amounts.overdue, color: 'var(--late)' },
    ].map((p) => {
        const share = total.value ? (p.value / total.value) * 100 : 0;
        const from = start;
        start += share;
        return {
            ...p,
            share,
            from,
            // A small gap between parts, unless one part is the whole ring
            length: share > 99.9 ? 100 : Math.max(share - 1.2, 0.6),
            href: invoicesRoutes.index({ query: { status: p.status, period: 'custom', from: props.range.from, to: props.range.to } }).url,
        };
    });
});
const percent = (share: number) => (share > 0 && share < 1 ? '<1%' : `${Math.round(share)}%`);
</script>

<template>
    <div class="flex items-center gap-6" data-test="invoiced">
        <div class="relative h-32 w-32 shrink-0">
            <svg
                viewBox="0 0 120 120"
                class="h-full w-full -rotate-90"
                role="img"
                :aria-label="`Invoiced ${formatMoney(total, currency)}: ${parts.map((p) => `${p.label} ${percent(p.share)}`).join(', ')}`"
            >
                <circle cx="60" cy="60" r="50" fill="none" stroke="var(--muted)" stroke-width="16" />
                <template v-for="p in parts" :key="p.key">
                    <circle
                        v-if="p.value > 0"
                        class="part"
                        cx="60"
                        cy="60"
                        r="50"
                        fill="none"
                        :stroke="p.color"
                        stroke-width="16"
                        pathLength="100"
                        :stroke-dasharray="`${p.length} 100`"
                        :stroke-dashoffset="-p.from"
                    />
                </template>
            </svg>
            <div class="absolute inset-0 grid place-content-center text-center">
                <span class="num font-bold tracking-tight">{{ formatWhole(total, currency) }}</span>
                <span class="text-xs text-muted-foreground">invoiced</span>
            </div>
        </div>
        <ul class="grid min-w-0 flex-1 gap-1">
            <li v-for="p in parts" :key="p.key">
                <Link :href="p.href" class="tap-area -mx-2 flex items-center gap-2 rounded-md px-2 py-1 text-sm transition-colors hover:bg-muted">
                    <i class="h-3 w-3 shrink-0 rounded-sm" :style="{ background: p.color }"></i>
                    <span class="min-w-0 flex-1">
                        <span class="block text-xs text-muted-foreground">{{ p.label }}</span>
                        <span class="num block font-medium">{{ formatWhole(p.value, currency) }}</span>
                    </span>
                    <span class="num text-xs text-muted-foreground">{{ percent(p.share) }}</span>
                </Link>
            </li>
        </ul>
    </div>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .part {
        animation: sweep var(--dur-long) var(--ease-out) both;
    }
}
@keyframes sweep {
    from {
        stroke-dasharray: 0 100;
    }
}
</style>
