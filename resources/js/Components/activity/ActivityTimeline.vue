<script setup lang="ts">
// History entries as a vertical timeline: who did what, what changed, when.
import { computed, type Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    ArrowRightLeft,
    BellRing,
    CircleCheck,
    CircleX,
    Eye,
    FilePlus2,
    Mail,
    Pencil,
    Repeat,
    RotateCcw,
    Trash2,
    UsersRound,
    Wallet,
} from 'lucide-vue-next';
import { formatMoney } from '@/lib/money';
import type { HistoryEntry } from '@/types';
import { dayLabel, formatDate, formatDateTime, timeAgo } from '@/lib/dates';

const props = defineProps<{
    entries: HistoryEntry[];
    // Group under day headings (the Activity page); off for the compact invoice panel
    grouped?: boolean;
}>();

const icons: Record<string, Component> = {
    created: FilePlus2,
    updated: Pencil,
    status: CircleCheck,
    deleted: Trash2,
    restored: RotateCcw,
    team: UsersRound,
    payment: Wallet,
    emailed: Mail,
    reminded: BellRing,
    viewed: Eye,
    accepted: CircleCheck,
    declined: CircleX,
    converted: ArrowRightLeft,
    recurring: Repeat,
};
const tones: Record<string, string> = {
    payment: 'bg-(--paid-bg) text-(--paid-fg)',
    accepted: 'bg-(--paid-bg) text-(--paid-fg)',
    declined: 'bg-(--overdue-bg) text-(--overdue-fg)',
    emailed: 'bg-(--sent-bg) text-(--sent-fg)',
    reminded: 'bg-(--partial-bg) text-(--partial-fg)',
    viewed: 'bg-(--viewed-bg) text-(--viewed-fg)',
    converted: 'bg-primary-soft text-primary',
    recurring: 'bg-primary-soft text-primary',
    created: 'bg-primary-soft text-primary',
    status: 'bg-(--paid-bg) text-(--paid-fg)',
    deleted: 'bg-(--overdue-bg) text-(--overdue-fg)',
    restored: 'bg-primary-soft text-primary',
    updated: 'bg-muted text-muted-foreground',
    team: 'bg-muted text-muted-foreground',
};

const groups = computed(() => {
    if (!props.grouped) return [{ label: null, items: props.entries }];
    const out: { label: string | null; items: HistoryEntry[] }[] = [];
    for (const e of props.entries) {
        const label = dayLabel(e.at);
        if (out.at(-1)?.label !== label) out.push({ label, items: [] });
        out.at(-1)!.items.push(e);
    }
    return out;
});

function value(change: HistoryEntry['changes'][number], v: unknown) {
    if (v === null || v === undefined || v === '') return '—';
    if (change.kind === 'money') return formatMoney(v as string | number, change.currency);
    if (change.kind === 'date') return formatDate(v as string);
    return String(v);
}
</script>

<template>
    <div class="grid gap-6">
        <section v-for="g in groups" :key="g.label ?? 'all'">
            <h3 v-if="g.label" class="mb-3 text-xs font-medium tracking-wide text-muted-foreground uppercase">{{ g.label }}</h3>
            <ol class="relative grid gap-4 before:absolute before:top-2 before:bottom-2 before:left-[15px] before:w-px before:bg-border">
                <li v-for="e in g.items" :key="e.id" class="relative flex gap-3">
                    <span class="relative z-1 grid h-8 w-8 shrink-0 place-items-center rounded-full ring-4 ring-card" :class="tones[e.kind]"
                        ><component :is="icons[e.kind]" class="h-4 w-4"
                    /></span>
                    <div class="min-w-0 flex-1 pt-1 text-sm">
                        <p class="leading-snug">
                            <span class="font-medium">{{ e.is_you ? 'You' : e.who }}</span><span
                                v-if="e.external"
                                class="ml-1 rounded bg-muted px-1 py-px text-[10px] font-medium text-muted-foreground"
                                >{{ e.external }}</span
                            >
                            {{ ' ' }}
                            <Link v-if="e.link" :href="e.link" class="hover:text-primary hover:underline">{{ e.text }}</Link>
                            <span v-else>{{ e.text }}</span>
                        </p>
                        <ul v-if="e.changes.length" class="mt-1.5 grid gap-1">
                            <li v-for="c in e.changes" :key="c.label" class="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                                <span class="font-medium text-foreground/80">{{ c.label }}</span>
                                <span class="num line-through decoration-muted-foreground/50">{{ value(c, c.from) }}</span>
                                <ArrowRight class="h-3 w-3" />
                                <span class="num text-foreground">{{ value(c, c.to) }}</span>
                            </li>
                        </ul>
                        <time class="mt-0.5 block text-xs text-muted-foreground" :datetime="e.at" :title="formatDateTime(e.at)">{{
                            timeAgo(e.at)
                        }}</time>
                    </div>
                </li>
            </ol>
        </section>
    </div>
</template>
