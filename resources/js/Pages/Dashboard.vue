<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Deferred, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, BellRing, ChartPie, ChartSpline, Check, CircleAlert, Clock, FileText, Settings, Users, Wallet, X } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InvoicedRing from '@/Components/dashboard/InvoicedRing.vue';
import Sparkline from '@/Components/dashboard/Sparkline.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import CountUp from '@/Components/ui/CountUp.vue';
import MoneyChart from '@/Components/dashboard/MoneyChart.vue';
import { formatMoney, formatWhole } from '@/lib/money';
import { formatDate } from '@/lib/dates';
import { started } from '@/lib/line';
import { skipEmptyStart } from '@/lib/utils';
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
        overdue: Kpi & { count: number; share: number };
        issued: Kpi;
    };
    invoiced: { paid: number; due: number; overdue: number };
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

/** The change since the last period; nothing when there's nothing to compare with. */
function delta(k: Kpi) {
    if (!k.previous) return null;
    const pct = Math.round(((k.value - k.previous) / k.previous) * 100);
    return { text: `${Math.abs(pct)}%`, up: pct >= 0 };
}
/** This period's invoices, whatever the status */
const inPeriod = (status: string) => invoicesRoutes.index({ query: { status, period: 'custom', from: props.range.from, to: props.range.to } }).url;
// From the same month as the chart below
const trend = (key: 'collected' | 'outstanding' | 'issued') =>
    started(skipEmptyStart(props.chart ?? [], (d) => d.collected + d.outstanding)).map((d) => d[key]);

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
        trend: trend('collected'),
        href: invoicesRoutes.index({ query: { status: 'paid' } }).url,
    },
    {
        key: 'outstanding',
        icon: Clock,
        chip: 'text-accent-soft-foreground',
        tint: 'tint-owed',
        label: 'Outstanding',
        value: props.kpis.outstanding.value,
        money: true,
        delta: delta(props.kpis.outstanding),
        good: 'down',
        sub: 'vs last period',
        trend: trend('outstanding'),
        href: inPeriod('unpaid'),
    },
    {
        key: 'overdue',
        icon: CircleAlert,
        chip: props.kpis.overdue.count ? 'text-overdue-fg' : 'text-muted-foreground',
        tint: props.kpis.overdue.count ? 'tint-late' : 'tint-count',
        label: 'Overdue',
        value: props.kpis.overdue.value,
        money: true,
        delta: null,
        danger: props.kpis.overdue.count > 0,
        sub: props.kpis.overdue.count ? `${props.kpis.overdue.share}% of unpaid` : 'Nothing overdue',
        href: invoicesRoutes.index({ query: { status: 'overdue' } }).url,
    },
    {
        key: 'issued',
        icon: FileText,
        chip: 'text-primary-soft-foreground',
        tint: 'tint-count',
        label: 'Issued',
        value: props.kpis.issued.value,
        money: false,
        delta: delta(props.kpis.issued),
        good: 'up',
        sub: 'vs last period',
        trend: trend('issued'),
        href: inPeriod('all'),
    },
]);
// One rule (#129): money coming in (collected, issued) is green when it rises and red when it falls; money still owed
// (outstanding) the other way round. Light shades on the navy card.
const tone = (c: { key: string; delta: { up: boolean } | null; good?: string }) => {
    const good = c.good === 'down' ? !c.delta?.up : c.delta?.up;
    if (c.key === 'collected') return good ? 'text-on-navy-up' : 'text-on-navy-down';
    return good ? 'text-paid-fg' : 'text-overdue-fg';
};

const chartRows = computed(() =>
    skipEmptyStart(props.chart ?? [], (d) => d.collected + d.outstanding).map((d) => ({
        ...d,
        other: d.outstanding,
        href: invoicesRoutes.index({ query: { status: 'all', period: 'custom', from: d.from, to: d.to } }).url,
    })),
);

const topMax = computed(() => Math.max(1, ...(props.topClients ?? []).map((c) => c.total)));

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

// A short list: 4 urgent invoices, 3 on a phone, and "View all" for the rest. The one draft always shows, like the row for several.
const urgent = computed(() => props.attention.filter((a) => a.tone !== 'draft').length);
const attentionRows = computed(() => props.attention.filter((a, i) => i < 4 || a.tone === 'draft'));
</script>

<template>
    <AuthenticatedLayout title="Dashboard">
        <!-- Not on phones: it wraps and pushes the numbers down -->
        <template #subtitle
            ><span class="max-sm:hidden">{{ greeting }}, {{ firstName }}. Here is where your money stands.</span></template
        >
        <!-- New account: a slim, dismissible getting-started card above the dashboard -->
        <section
            v-if="showWelcome"
            class="panel rise relative mb-6 flex flex-wrap items-center gap-x-4 gap-y-3 py-4 pr-12"
            style="--i: 1"
            aria-label="Getting started"
            data-test="welcome"
        >
            <div class="min-w-0 flex-1">
                <div class="font-semibold">Welcome, {{ firstName }}. Send your first invoice.</div>
                <ul class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    <li v-for="s in steps" :key="s.title">
                        <Link
                            :href="s.href"
                            class="inline-flex items-center gap-2 hover:underline"
                            :class="s.done ? 'text-muted-foreground line-through' : 'text-foreground'"
                        >
                            <Check v-if="s.done" class="ic text-paid-fg" aria-hidden="true" />
                            <component :is="s.icon" v-else class="ic text-muted-foreground" aria-hidden="true" />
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
                <X class="ic" />
            </button>
        </section>

        <!-- Period -->
        <div class="when rise mb-6 flex flex-wrap items-center" style="--i: 1">
            <div class="seg max-sm:w-full" role="tablist" aria-label="Period">
                <button
                    v-for="p in periods"
                    :key="p.value"
                    type="button"
                    role="tab"
                    :aria-selected="(showCustom ? 'custom' : period) === p.value"
                    :class="{ on: (showCustom ? 'custom' : period) === p.value }"
                    @click="setPeriod(p.value)"
                >
                    <!-- Short on phones so the four fit without clipping: Month · 3 months · Year · Custom (#173) -->
                    <span v-if="p.value === 'q'"><span class="max-sm:sr-only">Last </span>3 months</span
                    ><span v-else-if="p.label.startsWith('This ')"
                        ><span class="max-sm:sr-only">This {{ p.label.slice(5) }}</span
                        ><span class="sm:hidden" aria-hidden="true">{{ p.label.charAt(5).toUpperCase() + p.label.slice(6) }}</span></span
                    ><template v-else>{{ p.label }}</template>
                </button>
            </div>
            <div v-if="showCustom" class="dates flex flex-wrap items-center gap-2 text-sm">
                <input v-model="custom.from" type="date" class="field w-auto" aria-label="From" @change="applyCustom" />
                <span class="text-muted-foreground">to</span>
                <input v-model="custom.to" type="date" class="field w-auto" aria-label="To" @change="applyCustom" />
            </div>
            <span v-else class="dates text-sm text-muted-foreground">{{ range.label }}</span>
            <!-- Only when this period has more than one currency: they're never added together -->
            <div v-if="currencies.length > 1" class="seg cur" role="group" aria-label="Currency" data-test="currency">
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
        </div>

        <!-- KPIs -->
        <div class="kpis grid grid-cols-2">
            <Link
                v-for="(c, i) in cards"
                :key="c.key"
                :href="c.href"
                class="panel lift rise block"
                :class="c.tint ? ['tint', c.tint] : 'canopy'"
                :style="{ '--i': i + 2 }"
            >
                <div class="flex items-center justify-between gap-2 text-sm text-muted-foreground">
                    {{ c.label }}<component :is="c.icon" class="ic" :class="c.chip" aria-hidden="true" />
                </div>
                <div class="num truncate font-bold tracking-tight" :class="c.danger && 'text-overdue-fg'">
                    <CountUp
                        :key="currency"
                        :value="c.value"
                        :format="c.money ? (n: number) => formatWhole(n, currency) : undefined"
                        :delay="i * 60"
                    />
                </div>
                <div v-if="c.delta || !c.trend" class="truncate text-xs">
                    <span v-if="c.delta" class="mr-1 font-medium" :class="tone(c)" data-test="change"
                        >{{ c.delta.up ? '▲' : '▼' }} {{ c.delta.text }}</span
                    >
                    <span class="text-muted-foreground">{{ c.sub }}</span>
                </div>
                <div v-if="c.trend" class="trend"><Sparkline :values="c.trend" /></div>
                <div v-else class="share"><i :style="{ width: kpis.overdue.share + '%' }"></i></div>
            </Link>
        </div>

        <!-- Two columns on a computer, each box as tall as what's in it; phones read them in the order of --o -->
        <div class="duo mt-stack">
            <div>
                <section class="panel rise" style="--i: 6; --o: 1" aria-labelledby="h-chart">
                    <div class="mb-1 flex flex-wrap items-center justify-between gap-3">
                        <!-- No total here: the Collected card above has it -->
                        <h2 id="h-chart" class="ct"><ChartSpline aria-hidden="true" />Money in</h2>
                        <div class="flex gap-4 text-xs text-muted-foreground">
                            <span class="flex items-center gap-2"
                                ><i class="h-1 w-4 rounded-full" style="background: var(--line-in)"></i>Collected</span
                            >
                            <span class="flex items-center gap-2"
                                ><i class="h-1 w-4 rounded-full" style="background: var(--line-soft)"></i>Outstanding</span
                            >
                        </div>
                    </div>
                    <Deferred data="chart">
                        <template #fallback
                            ><div class="mt-3 h-64 pb-8 pl-12"><div class="skel h-full"></div></div
                        ></template>
                        <MoneyChart :currency="currency" :data="chartRows" other="Outstanding" class="mt-3" />
                    </Deferred>
                </section>

                <section class="panel rise pb-3" style="--i: 9; --o: 4" aria-labelledby="h-rec">
                    <div class="mb-2 flex items-center justify-between gap-3">
                        <h2 id="h-rec" class="ct"><FileText aria-hidden="true" />Recent invoices</h2>
                        <Link :href="invoicesRoutes.index().url" class="tap-area text-sm font-medium text-primary hover:underline">View all</Link>
                    </div>
                    <ul v-if="recent.length" class="recent -mx-2">
                        <li v-for="(r, i) in recent" :key="r.id" :class="i > 2 && 'max-sm:hidden'">
                            <Link
                                :href="invoicesRoutes.show(r.id).url"
                                class="flex min-h-12 items-center gap-3 rounded-md px-2 py-2 text-sm transition-colors hover:bg-muted"
                            >
                                <span class="min-w-0 flex-1">
                                    <b class="block truncate font-medium">{{ r.client?.name ?? r.to_name ?? '—' }}</b>
                                    <span class="block text-xs text-muted-foreground">{{ r.invoice_number }} · due {{ formatDate(r.due_date) }}</span>
                                </span>
                                <span class="flex shrink-0 items-center gap-1 max-sm:flex-col-reverse max-sm:items-end sm:gap-3">
                                    <StatusBadge :status="r.display_status" />
                                    <span class="num text-right font-medium sm:w-28">{{ formatMoney(r.total, r.currency) }}</span>
                                </span>
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="pb-3 text-sm text-muted-foreground">
                        {{ hasInvoices ? 'Everything recent is under Needs attention.' : 'Your invoices show here.' }}
                    </p>
                </section>
            </div>
            <div>
                <!-- A short list of what to do next. Send opens the email, so nothing is marked sent that never went out -->
                <section class="panel rise pb-3" style="--i: 7; --o: 2" aria-labelledby="h-att">
                    <div class="mb-2 flex items-center justify-between gap-3">
                        <!-- No count here: the Overdue card has it, and the red rows below show it -->
                        <h2 id="h-att" class="ct"><BellRing aria-hidden="true" />Needs attention</h2>
                        <Link
                            v-if="urgent > 3"
                            :href="invoicesRoutes.index({ query: { status: 'unpaid' } }).url"
                            class="tap-area text-sm font-medium text-primary hover:underline"
                            :class="urgent === 4 && 'sm:hidden'"
                            >View all</Link
                        >
                    </div>
                    <ul v-if="attention.length || drafts > 1" class="-mx-2 [&>li]:min-w-0">
                        <li v-for="(a, i) in attentionRows" :key="a.id" :class="i > 2 && a.tone !== 'draft' && 'max-sm:hidden'">
                            <div class="relative flex min-h-12 items-center gap-3 rounded-md px-2 py-1 transition-colors hover:bg-muted">
                                <span class="h-2 w-2 shrink-0 rounded-full" :style="{ background: `var(--${a.tone}-fg)` }"></span>
                                <!-- Its ::after covers the row, so the whole row is the tap target -->
                                <Link :href="invoicesRoutes.show(a.id).url" class="min-w-0 flex-1 after:absolute after:inset-0 after:content-['']">
                                    <b class="block truncate text-sm font-medium">{{ a.client }}</b>
                                    <div class="wrap-line truncate text-xs">
                                        <span class="text-muted-foreground">{{ a.number }} · </span
                                        ><span :style="{ color: `var(--${a.tone}-fg)` }">{{ a.label }}</span>
                                    </div>
                                </Link>
                                <div class="relative flex shrink-0 items-center gap-2">
                                    <Link
                                        v-if="a.action === 'send' && can.edit"
                                        :href="invoicesRoutes.show(a.id, { query: { send: 1 } }).url"
                                        class="btn-secondary btn-sm"
                                        data-test="send-draft"
                                        >Send</Link
                                    >
                                    <span class="num text-sm font-medium">{{ formatMoney(a.total, a.currency) }}</span>
                                </div>
                            </div>
                        </li>
                        <li v-if="drafts > 1">
                            <Link
                                :href="invoicesRoutes.index({ query: { status: 'draft' } }).url"
                                class="flex min-h-12 items-center gap-3 rounded-md px-2 py-2 text-sm transition-colors hover:bg-muted"
                                data-test="drafts-row"
                            >
                                <span class="h-2 w-2 shrink-0 rounded-full bg-draft-fg"></span>
                                <span class="flex-1"
                                    ><b class="font-medium">{{ drafts }} drafts</b> <span class="text-muted-foreground">not sent yet</span></span
                                >
                                <ArrowRight class="ic text-muted-foreground" />
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="pb-3 text-sm text-muted-foreground">All caught up. Nothing is overdue or waiting to be sent.</p>
                </section>

                <section class="panel rise" style="--i: 8; --o: 3" aria-labelledby="h-ring">
                    <h2 id="h-ring" class="ct mb-4"><ChartPie aria-hidden="true" />Invoiced this period</h2>
                    <InvoicedRing :amounts="invoiced" :currency="currency" :range="range" />
                </section>

                <section class="panel rise" style="--i: 10; --o: 5" aria-labelledby="h-top">
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <h2 id="h-top" class="ct"><Users aria-hidden="true" />Top clients</h2>
                        <Link :href="clientsRoutes.index().url" class="tap-area text-sm font-medium text-primary hover:underline">View all</Link>
                    </div>
                    <Deferred data="topClients">
                        <template #fallback
                            ><div class="grid gap-4"><div v-for="n in 4" :key="n" class="skel h-8"></div></div
                        ></template>
                        <ul v-if="topClients?.length" class="grid gap-4">
                            <li v-for="(c, i) in topClients" :key="c.id ?? 'other'" class="tap-row">
                                <div class="mb-2 flex justify-between gap-3 text-sm">
                                    <Link v-if="c.id" :href="clientsRoutes.show(c.id).url" class="truncate hover:underline">{{ c.name }}</Link><span
                                        v-else
                                        class="text-muted-foreground"
                                        >{{ c.name }}</span
                                    ><span class="num shrink-0 font-medium">{{ formatWhole(c.total, currency) }}</span>
                                </div>
                                <div class="h-2 overflow-hidden rounded-full bg-muted">
                                    <div
                                        class="h-full origin-left rounded-full"
                                        :style="{
                                            width: (c.total / topMax) * 100 + '%',
                                            background: c.id
                                                ? 'linear-gradient(90deg, var(--line-in), var(--line-soft))'
                                                : 'color-mix(in srgb, var(--muted-foreground) 45%, transparent)',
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
        </div>
    </AuthenticatedLayout>
</template>
