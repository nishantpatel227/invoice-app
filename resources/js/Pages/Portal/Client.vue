<script setup lang="ts">
import { computed } from 'vue';
import { ChevronRight, Download, Clock, CircleCheck, FileCheck } from 'lucide-vue-next';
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
    statementUrl: string | null;
    outstanding?: Record<string, number> | [];
}>();
const owed = computed(() => Object.entries(props.outstanding ?? {}).filter(([, v]) => (v as number) > 0) as [string, number][]);
const open = computed(() => props.invoices.filter((i) => ['sent', 'viewed', 'partial', 'overdue'].includes(i.status)));
const closed = computed(() => props.invoices.filter((i) => !open.value.includes(i)));
</script>

<template>
    <PortalLayout :title="`Your invoices from ${business.name}`" :business="business">
        <div class="hero-ink rise mb-10 px-2 pt-4 sm:px-0 sm:pt-8" style="--i: 1">
            <h1 class="home-title">Hi {{ client.name }}</h1>
            <p class="mt-4 text-lg">Everything {{ business.name }} has sent you, in one place.</p>
        </div>

        <div class="band rise mb-6 flex flex-wrap gap-x-18 gap-y-6 canopy" style="--i: 2">
            <div>
                <div class="text-muted-foreground">You owe</div>
                <div v-if="owed.length" class="num mt-1 text-3xl font-bold tracking-tight">
                    <div v-for="[cur, v] in owed" :key="cur">{{ formatMoney(v, cur) }}</div>
                </div>
                <div v-else class="mt-1 text-3xl font-bold tracking-tight">Nothing. All paid up!</div>
            </div>
            <div>
                <div class="text-muted-foreground">Open invoices</div>
                <div class="num mt-1 text-3xl font-bold tracking-tight">{{ open.length }}</div>
            </div>
            <a v-if="statementUrl && owed.length" :href="statementUrl" target="_blank" class="btn-duo self-center sm:ml-auto"
                ><Download class="ic" />Download statement</a
            >
        </div>

        <template
            v-for="group in [
                { title: 'To pay', icon: Clock, rows: open, empty: 'No open invoices.' },
                { title: 'Paid', icon: CircleCheck, rows: closed, empty: null },
                { title: 'Estimates', icon: FileCheck, rows: estimates, empty: null },
            ]"
            :key="group.title"
        >
            <section v-if="group.rows.length || group.empty" class="sheet rise mb-6 px-3! pb-3! sm:px-6! sm:pb-6!" style="--i: 3">
                <h2 class="ct px-3 pb-2"><component :is="group.icon" aria-hidden="true" />{{ group.title }}</h2>
                <ul>
                    <li v-for="d in group.rows" :key="d.url">
                        <a :href="d.url" class="flex items-center gap-3 rounded-lg px-3 py-4 transition-colors hover:bg-pill">
                            <div class="min-w-0 flex-1">
                                <div class="text-lg font-semibold">{{ d.number }}</div>
                                <div class="text-sm text-muted-foreground">
                                    <template v-if="d.due_date && group.title === 'To pay'">Due {{ formatDate(d.due_date) }}</template>
                                    <template v-else-if="d.valid_until && group.title === 'Estimates'"
                                        >Valid to {{ formatDate(d.valid_until) }}</template
                                    >
                                    <template v-else>Issued {{ formatDate(d.date) }}</template>
                                </div>
                            </div>
                            <div class="grid justify-items-end gap-1">
                                <span class="num text-lg font-semibold">{{
                                    formatMoney(group.title === 'To pay' ? d.balance : d.total, d.currency)
                                }}</span>
                                <StatusBadge :status="d.status" />
                            </div>
                            <ChevronRight class="ic text-muted-foreground" />
                        </a>
                    </li>
                    <li v-if="!group.rows.length" class="px-3 py-6 text-muted-foreground">{{ group.empty }}</li>
                </ul>
            </section>
        </template>
    </PortalLayout>
</template>
