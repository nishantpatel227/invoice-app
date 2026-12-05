<script setup lang="ts">
import { computed } from 'vue';
import { ChevronRight } from 'lucide-vue-next';
import PortalLayout from '@/Layouts/PortalLayout.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import type { Business } from '@/types';
import { formatMoney } from '@/lib/money';
import { formatDate } from '@/lib/dates';

interface PortalRow {
    number: string;
    date: string | null;
    due_date: string | null;
    valid_until: string | null;
    total: number;
    balance: number;
    currency: string;
    status: string;
    url: string;
}

const props = defineProps<{
    business: Business;
    client: { name: string };
    invoices: PortalRow[];
    estimates: PortalRow[];
    outstanding?: Record<string, number> | [];
}>();
const owed = computed(() => Object.entries(props.outstanding ?? {}).filter(([, v]) => (v as number) > 0) as [string, number][]);
const open = computed(() => props.invoices.filter((i) => ['sent', 'viewed', 'partial', 'overdue'].includes(i.status)));
const closed = computed(() => props.invoices.filter((i) => !open.value.includes(i)));
</script>

<template>
    <PortalLayout :title="`Your invoices from ${business.name}`" :business="business">
        <div class="rise mb-6" style="--i: 1">
            <h1 class="text-2xl font-semibold tracking-tight">Hi {{ client.name }}</h1>
            <p class="mt-1 text-muted-foreground">Everything {{ business.name }} has sent you, in one place.</p>
        </div>

        <div class="rise mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" style="--i: 2">
            <div class="panel">
                <div class="text-sm text-muted-foreground">You owe</div>
                <div v-if="owed.length" class="num mt-1 text-2xl font-semibold">
                    <div v-for="[cur, v] in owed" :key="cur">{{ formatMoney(v, cur) }}</div>
                </div>
                <div v-else class="mt-1 text-2xl font-semibold text-(--paid-fg)">Nothing. All paid up!</div>
            </div>
            <div class="panel">
                <div class="text-sm text-muted-foreground">Open invoices</div>
                <div class="num mt-1 text-2xl font-semibold">{{ open.length }}</div>
            </div>
        </div>

        <template
            v-for="group in [
                { title: 'To pay', rows: open, empty: 'No open invoices.' },
                { title: 'Paid', rows: closed, empty: null },
                { title: 'Estimates', rows: estimates, empty: null },
            ]"
            :key="group.title"
        >
            <section v-if="group.rows.length || group.empty" class="panel rise mb-5 p-0" style="--i: 3">
                <h2 class="px-5 pt-4 pb-2 font-semibold">{{ group.title }}</h2>
                <ul class="divide-y divide-border border-t border-border">
                    <li v-for="d in group.rows" :key="d.url">
                        <a :href="d.url" class="flex items-center gap-3 px-5 py-3.5 transition-colors hover:bg-muted/60">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium">{{ d.number }}</div>
                                <div class="text-xs text-muted-foreground">
                                    Issued {{ formatDate(d.date)
                                    }}<template v-if="d.due_date && group.title === 'To pay'"> · due {{ formatDate(d.due_date) }}</template
                                    ><template v-if="d.valid_until && group.title === 'Estimates'">
                                        · valid to {{ formatDate(d.valid_until) }}</template
                                    >
                                </div>
                            </div>
                            <StatusBadge :status="d.status" />
                            <span class="num w-28 text-right font-semibold">{{
                                formatMoney(group.title === 'To pay' ? d.balance : d.total, d.currency)
                            }}</span>
                            <ChevronRight class="ic text-muted-foreground" />
                        </a>
                    </li>
                    <li v-if="!group.rows.length" class="px-5 py-6 text-sm text-muted-foreground">{{ group.empty }}</li>
                </ul>
            </section>
        </template>
    </PortalLayout>
</template>
