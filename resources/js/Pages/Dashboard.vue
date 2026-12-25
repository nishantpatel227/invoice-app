<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Deferred, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, Check, CircleAlert, Clock, FileText, Settings, Users, Wallet, X } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import CountUp from '@/Components/ui/CountUp.vue';
import MoneyChart from '@/Components/dashboard/MoneyChart.vue';
import { formatMoney, formatWhole } from '@/lib/money';
import { formatDate } from '@/lib/dates';
import { plural, skipEmptyStart } from '@/lib/utils';
import { useCan } from '@/lib/can';
import { dashboard, setup } from '@/routes';
import clientsRoutes from '@/routes/clients';
import invoicesRoutes from '@/routes/invoices';
import businessRoutes from '@/routes/business';
import type { Invoice } from '@/types';
import type { AttentionRow, ChartBucket, Kpi, TopClient } from '@/types/dashboard';

const can = useCan();
const props = defineProps<{
    period: string;
    /** The currency the totals are in, and every one the business has invoiced in */
    currency: string;
    currencies: string[];
    range: { from: string; to: string; label: string };
    hasInvoices: boolean;
    hasClients: boolean;
    hasBusinessName: boolean;
    kpis: {
        collected: Kpi;
        outstanding: Kpi;
        overdue: Kpi & { count: number };
        issued: Kpi;
    };
    attention: AttentionRow[];
    drafts: number;
    recent: Invoice[];
    chart?: ChartBucket[];
    topClients?: TopClient[];
}>();

const user = computed(() => usePage().props.auth.user);
const firstName = computed(() => (user.value?.name ?? '').split(' ')[0]);
const greeting = computed(() => {
    const h = new Date().getHours();
    return h < 12 ? 'Good morning' : h < 18 ? 'Good afternoon' : 'Good evening';
});

const periods = [
    { value: 'month', label: 'This month' },
    { value: 'q', label: 'Last 3 months' },
    { value: 'year', label: 'This year' },
    { value: 'custom', label: 'Custom' },
];
const custom = ref({ from: props.range.from, to: props.range.to });
const showCustom = ref(props.period === 'custom');

function setPeriod(value: string) {
    showCustom.value = value === 'custom';
    if (value === 'custom') return;
    router.get(dashboard().url, { period: value }, { preserveState: true, preserveScroll: true });
}
function applyCustom() {
    if (!custom.value.from || !custom.value.to) return;
    router.get(dashboard().url, { period: 'custom', from: custom.value.from, to: custom.value.to }, { preserveState: true, preserveScroll: true });
}

const setCurrency = (currency: string) => router.get(dashboard().url, { currency }, { preserveState: true, preserveScroll: true });

function delta(k: Kpi) {
    if (k.previous === undefined) return null;
    if (!k.previous) return k.value ? { text: 'New this period', up: true, isNew: true } : null;
    const pct = Math.round(((k.value - k.previous) / k.previous) * 100);
    return { text: `${Math.abs(pct)}%`, up: pct >= 0, isNew: false };
}

const cards = computed(() => [
    {
        key: 'collected',
        icon: Wallet,
        chip: 'bg-muted text-foreground',
        label: 'Collected',
        value: props.kpis.collected.value,
        money: true,
        delta: delta(props.kpis.collected),
        good: 'up',
        sub: 'vs last period',
        href: invoicesRoutes.index({ query: { status: 'paid' } }).url,
    },
    {
        key: 'outstanding',
        icon: Clock,
        chip: 'bg-accent-soft text-accent-soft-foreground',
        label: 'Outstanding',
        value: props.kpis.outstanding.value,
        money: true,
        delta: delta(props.kpis.outstanding),
        good: 'down',
        sub: 'vs last period',
        href: invoicesRoutes.index({ query: { status: 'sent' } }).url,
    },
    {
        key: 'overdue',
        icon: CircleAlert,
        chip: props.kpis.overdue.count ? 'bg-overdue-bg text-overdue-fg' : 'bg-muted text-muted-foreground',
        label: 'Overdue',
        value: props.kpis.overdue.value,
        money: true,
        delta: null,
        danger: props.kpis.overdue.count > 0,
        sub: props.kpis.overdue.count ? plural(props.kpis.overdue.count, 'invoice') + ' right now' : 'Nothing overdue',
        href: invoicesRoutes.index({ query: { status: 'overdue' } }).url,
    },
    {
        key: 'issued',
        icon: FileText,
        chip: 'bg-muted text-muted-foreground',
        label: 'Issued',
        value: props.kpis.issued.value,
        money: false,
        delta: delta(props.kpis.issued),
        good: 'up',
        sub: 'vs last period',
        href: invoicesRoutes.index().url,
    },
]);
// One rule (#129): money coming in (collected, issued) is green when it rises and red when it falls; money still owed
// (outstanding) the other way round. A first period with nothing to compare is neutral. Light shades on the navy card.
const tone = (c: { key: string; delta: { up: boolean; isNew: boolean } | null; good?: string }) => {
    if (!c.delta || c.delta.isNew) return c.key === 'collected' ? '' : 'text-muted-foreground';
    const good = c.good === 'down' ? !c.delta.up : c.delta.up;
    if (c.key === 'collected') return good ? 'text-on-navy-up' : 'text-on-navy-down';
    return good ? 'text-paid-fg' : 'text-overdue-fg';
};

const overdueCount = computed(() => props.attention.filter((a) => a.tone === 'overdue').length);
const chartTotal = computed(() => (props.chart ?? []).reduce((s, d) => s + d.collected, 0));
const topMax = computed(() => Math.max(1, ...(props.topClients ?? []).map((c) => c.total)));

const sending = ref<number | null>(null);
function markSent(row: AttentionRow) {
    sending.value = row.id;
    router.put(invoicesRoutes.updateStatus(row.id).url, { status: 'sent' }, { preserveScroll: true, onFinish: () => (sending.value = null) });
}

const steps = computed(() => [
    {
        icon: Settings,
        title: 'Business details',
        href: props.hasBusinessName ? businessRoutes.edit().url : setup().url,
        done: props.hasBusinessName,
        optional: false,
    },
    { icon: Users, title: 'First client', href: clientsRoutes.create().url, done: props.hasClients, optional: true },
]);

// Hidden until mounted so the server render and the browser agree; then shown unless this user closed it.
const welcomeKey = computed(() => `involeaf:welcome-dismissed:${user.value?.id ?? ''}`);
const welcomeDismissed = ref(true);
onMounted(() => {
    try {
        welcomeDismissed.value = localStorage.getItem(welcomeKey.value) === '1';
    } catch {
        welcomeDismissed.value = false;
    }
});
const showWelcome = computed(() => !props.hasInvoices && !welcomeDismissed.value);
function dismissWelcome() {
    welcomeDismissed.value = true;
    try {
        localStorage.setItem(welcomeKey.value, '1');
    } catch {
        // Private mode: it stays hidden until the page reloads.
    }
}
</script>

<template>
    <AuthenticatedLayout title="Dashboard" :subtitle="`${greeting}, ${firstName}. Here is where your money stands.`">
        <!-- New account: a slim, dismissible getting-started card above the dashboard -->
        <section
            v-if="showWelcome"
            class="panel rise relative mb-5 flex flex-wrap items-center gap-x-4 gap-y-3 py-4 pr-12"
            style="--i: 1"
            aria-label="Getting started"
            data-test="welcome"
        >
            <div class="min-w-0 flex-1">
                <div class="font-semibold">Welcome, {{ firstName }}. Send your first invoice.</div>
                <ul class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    <li v-for="s in steps" :key="s.title">
                        <Link
                            :href="s.href"
                            class="inline-flex items-center gap-1.5 hover:underline"
                            :class="s.done ? 'text-muted-foreground line-through' : 'text-foreground'"
                        >
                            <Check v-if="s.done" class="h-4 w-4 text-paid-fg" aria-hidden="true" />
                            <component :is="s.icon" v-else class="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                            {{ s.title }}<span v-if="s.optional" class="ml-1 text-muted-foreground">(optional)</span>
                        </Link>
                    </li>
                </ul>
            </div>
            <Link :href="invoicesRoutes.create().url" class="btn-primary max-sm:hidden">New invoice<ArrowRight class="ic" /></Link>
            <button
                type="button"
                class="absolute top-3 right-3 grid h-8 w-8 place-items-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                aria-label="Hide getting started"
                data-test="dismiss-welcome"
                @click="dismissWelcome"
            >
                <X class="h-4 w-4" />
            </button>
        </section>

        <!-- Period -->
        <div class="rise mb-5 flex flex-wrap items-center justify-between gap-3" style="--i: 1">
            <div class="seg" role="tablist" aria-label="Period">
                <button
                    v-for="p in periods"
                    :key="p.value"
                    type="button"
                    role="tab"
                    :aria-selected="(showCustom ? 'custom' : period) === p.value"
                    :class="{ on: (showCustom ? 'custom' : period) === p.value }"
                    @click="setPeriod(p.value)"
                >
                    <span v-if="p.value === 'q'"><span class="max-sm:sr-only">Last </span>3 months</span><template v-else>{{ p.label }}</template>
                </button>
            </div>
            <div v-if="showCustom" class="flex flex-wrap items-center gap-2 text-sm">
                <input v-model="custom.from" type="date" class="field w-auto" aria-label="From" @change="applyCustom" />
                <span class="text-muted-foreground">to</span>
                <input v-model="custom.to" type="date" class="field w-auto" aria-label="To" @change="applyCustom" />
            </div>
            <span v-else class="text-sm text-muted-foreground">{{ range.label }}</span>
        </div>

        <!-- One currency at a time: they're never added together -->
        <div v-if="currencies.length > 1" class="seg rise mb-5 w-fit" role="group" aria-label="Currency" data-test="currency">
            <button
                v-for="c in currencies"
                :key="c"
                type="button"
                :aria-pressed="currency === c"
                :class="{ on: currency === c }"
                @click="setCurrency(c)"
            >
                {{ c }}
            </button>
        </div>

        <!-- KPIs -->
        <div class="grid grid-cols-2 gap-3 md:gap-4 lg:grid-cols-4">
            <Link
                v-for="(c, i) in cards"
                :key="c.key"
                :href="c.href"
                class="panel lift rise block"
                :class="i === 0 && 'canopy'"
                :style="{ '--i': i + 2 }"
            >
                <div class="flex items-center justify-between gap-2 text-sm text-muted-foreground">
                    {{ c.label
                    }}<span class="grid h-7 w-7 shrink-0 place-items-center rounded-full" :class="c.chip"
                        ><component :is="c.icon" class="ic" aria-hidden="true"
                    /></span>
                </div>
                <div class="num mt-1 truncate text-xl font-bold tracking-tight md:text-3xl" :class="c.danger && 'text-overdue-fg'">
                    <CountUp
                        :key="currency"
                        :value="c.value"
                        :format="c.money ? (n: number) => formatWhole(n, currency) : undefined"
                        :delay="i * 60"
                    />
                </div>
                <div class="mt-1 truncate text-xs">
                    <span v-if="c.delta" class="mr-1 font-medium" :class="tone(c)" data-test="change"
                        ><template v-if="!c.delta.isNew">{{ c.delta.up ? '▲' : '▼' }} </template>{{ c.delta.text }}</span
                    >
                    <span v-if="!c.delta?.isNew" class="text-muted-foreground">{{ c.sub }}</span>
                </div>
            </Link>
        </div>

        <div class="mt-5 grid grid-cols-1 gap-stack xl:grid-cols-[1.6fr_1fr]">
            <!-- Chart -->
            <section class="panel rise" style="--i: 6" aria-labelledby="h-chart">
                <div class="mb-1 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 id="h-chart" class="text-lg font-semibold">Money in</h2>
                        <p class="text-sm text-muted-foreground">
                            <Deferred data="chart"
                                ><template #fallback><span class="skel inline-block h-4 w-32 align-middle"></span></template
                                >{{ formatWhole(chartTotal, currency) }} collected</Deferred
                            >
                        </p>
                    </div>
                    <div class="flex gap-4 text-xs text-muted-foreground">
                        <span class="flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-sm bg-primary"></i>Collected</span>
                        <span class="flex items-center gap-1.5"
                            ><i class="h-2.5 w-2.5 rounded-sm border border-accent-edge bg-accent"></i>Outstanding</span
                        >
                    </div>
                </div>
                <Deferred data="chart">
                    <template #fallback
                        ><div class="mt-3 flex h-64 items-end justify-around gap-4 pb-7 pl-12">
                            <div v-for="h in [35, 80, 55]" :key="h" class="skel w-10" :style="{ height: h + '%' }"></div></div
                    ></template>
                    <MoneyChart :currency="currency" :data="skipEmptyStart(chart ?? [], (d) => d.collected + d.outstanding)" class="mt-3" />
                </Deferred>
            </section>

            <!-- Needs attention -->
            <section
                class="panel rise flex flex-col"
                :class="attention.length || drafts > 1 ? 'max-xl:order-first' : ''"
                style="--i: 7"
                aria-labelledby="h-att"
            >
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2 id="h-att" class="text-lg font-semibold">Needs attention</h2>
                    <span v-if="overdueCount" class="rounded-full bg-overdue-bg px-2 py-0.5 text-xs font-medium text-overdue-fg"
                        >{{ overdueCount }} overdue</span
                    >
                </div>
                <ul v-if="attention.length || drafts > 1" class="-mx-2 grid gap-1">
                    <li v-for="(a, i) in attention" :key="a.id" class="rise" :style="{ '--i': 8 + i }">
                        <div class="flex items-center gap-3 rounded-md px-2 py-2.5 transition-colors hover:bg-muted">
                            <span class="h-2.5 w-2.5 shrink-0 rounded-full" :style="{ background: `var(--${a.tone}-fg)` }"></span>
                            <Link :href="invoicesRoutes.show(a.id).url" class="min-w-0 flex-1">
                                <b class="block truncate text-sm font-medium">{{ a.client }}</b>
                                <div class="truncate text-xs">
                                    <span class="text-muted-foreground">{{ a.number }} · </span
                                    ><span :style="{ color: `var(--${a.tone}-fg)` }">{{ a.label }}</span>
                                </div>
                            </Link>
                            <div class="flex shrink-0 flex-col items-end gap-1.5 sm:flex-row sm:items-center sm:gap-3">
                                <span class="num text-sm font-medium">{{ formatMoney(a.total, a.currency) }}</span>
                                <button
                                    v-if="a.action === 'send' && can.edit"
                                    type="button"
                                    class="btn-secondary btn-sm"
                                    :disabled="sending === a.id"
                                    @click="markSent(a)"
                                >
                                    Mark sent
                                </button>
                                <Link v-else :href="invoicesRoutes.show(a.id).url" class="btn-secondary btn-sm">{{
                                    a.action === 'remind' ? 'Follow up' : 'View'
                                }}</Link>
                            </div>
                        </div>
                    </li>
                    <li v-if="drafts > 1" class="rise" :style="{ '--i': 8 + attention.length }">
                        <Link
                            :href="invoicesRoutes.index({ query: { status: 'draft' } }).url"
                            class="flex items-center gap-3 rounded-md px-2 py-2.5 text-sm transition-colors hover:bg-muted"
                            data-test="drafts-row"
                        >
                            <span class="h-2.5 w-2.5 shrink-0 rounded-full bg-draft-fg"></span>
                            <span class="flex-1"
                                ><b class="font-medium">{{ drafts }} drafts</b> <span class="text-muted-foreground">not sent yet</span></span
                            >
                            <ArrowRight class="ic text-muted-foreground" />
                        </Link>
                    </li>
                </ul>
                <div v-else class="soft-brand grid flex-1 place-items-center rounded-md p-6 text-center text-sm text-muted-foreground">
                    All caught up. Nothing is overdue or waiting to be sent.
                </div>
            </section>
        </div>

        <div class="mt-5 grid grid-cols-1 gap-stack xl:grid-cols-[1.5fr_1fr]">
            <!-- Recent invoices -->
            <section class="panel rise p-0" style="--i: 8" aria-labelledby="h-rec">
                <div class="flex items-center justify-between gap-3 px-5 pt-5 pb-3">
                    <h2 id="h-rec" class="text-lg font-semibold">Recent invoices</h2>
                    <Link :href="invoicesRoutes.index().url" class="text-sm font-medium text-primary hover:underline">View all</Link>
                </div>
                <div class="relative hidden overflow-x-auto md:block">
                    <table class="w-full text-sm">
                        <thead class="bg-muted/60 text-left text-xs text-muted-foreground">
                            <tr>
                                <th class="px-5 py-2.5 font-medium">Invoice</th>
                                <th class="px-2 py-2.5 font-medium">Client</th>
                                <th class="px-2 py-2.5 font-medium">Status</th>
                                <th class="px-2 py-2.5 font-medium">Due</th>
                                <th class="px-5 py-2.5 text-right font-medium">Amount</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="r in recent"
                                :key="r.id"
                                class="cursor-pointer transition-colors hover:bg-muted/60"
                                @click="router.visit(invoicesRoutes.show(r.id).url)"
                            >
                                <td class="px-5 py-3 font-medium">
                                    <Link :href="invoicesRoutes.show(r.id).url" @click.stop>{{ r.invoice_number }}</Link>
                                </td>
                                <td class="max-w-48 truncate px-2 py-3">{{ r.client?.name ?? r.to_name ?? '—' }}</td>
                                <td class="px-2 py-3"><StatusBadge :status="r.display_status" /></td>
                                <td class="px-2 py-3 whitespace-nowrap text-muted-foreground">
                                    {{ formatDate(r.due_date, { month: 'short', day: 'numeric' }) }}
                                </td>
                                <td class="num px-5 py-3 text-right font-medium whitespace-nowrap">{{ formatMoney(r.total, r.currency) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <ul class="md:hidden">
                    <li v-for="r in recent" :key="r.id">
                        <Link
                            :href="invoicesRoutes.show(r.id).url"
                            class="flex items-center justify-between gap-3 px-5 py-3 transition-colors hover:bg-muted/60"
                        >
                            <div class="min-w-0">
                                <div class="truncate text-sm font-medium">{{ r.client?.name ?? r.to_name ?? '—' }}</div>
                                <div class="text-xs text-muted-foreground">
                                    {{ r.invoice_number }} · due {{ formatDate(r.due_date, { month: 'short', day: 'numeric' }) }}
                                </div>
                            </div>
                            <div class="grid shrink-0 justify-items-end gap-1">
                                <span class="num text-sm font-medium">{{ formatMoney(r.total, r.currency) }}</span><StatusBadge
                                    :status="r.display_status"
                                />
                            </div>
                        </Link>
                    </li>
                </ul>
            </section>

            <!-- Top clients -->
            <section class="panel rise" style="--i: 9" aria-labelledby="h-top">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h2 id="h-top" class="text-lg font-semibold">Top clients</h2>
                    <span class="text-xs text-muted-foreground">Collected this period</span>
                </div>
                <Deferred data="topClients">
                    <template #fallback
                        ><div class="grid gap-4"><div v-for="n in 4" :key="n" class="skel h-8"></div></div
                    ></template>
                    <ul v-if="topClients?.length" class="grid gap-4">
                        <li v-for="(c, i) in topClients" :key="c.id">
                            <div class="mb-1.5 flex justify-between gap-3 text-sm">
                                <Link :href="clientsRoutes.show(c.id).url" class="truncate hover:underline">{{ c.name }}</Link><span
                                    class="num shrink-0 font-medium"
                                    >{{ formatWhole(c.total, currency) }}</span
                                >
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-muted">
                                <div
                                    class="h-full origin-left rounded-full"
                                    :style="{
                                        width: (c.total / topMax) * 100 + '%',
                                        background: 'var(--button)',
                                        animation: `growx var(--dur-long) var(--ease-out) ${0.4 + i * 0.07}s both`,
                                    }"
                                ></div>
                            </div>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">No payments in this period yet.</p>
                </Deferred>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
