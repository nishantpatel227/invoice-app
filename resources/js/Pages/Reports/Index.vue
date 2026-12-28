<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { DropdownMenuContent, DropdownMenuItem, DropdownMenuPortal, DropdownMenuRoot, DropdownMenuTrigger } from 'reka-ui';
import { ChevronDown, Download, FileSpreadsheet, Receipt, Users, Hourglass, Wallet, ChartColumn, Percent } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SelectField from '@/Components/ui/SelectField.vue';
import { formatMoney } from '@/lib/money';
import { formatDate } from '@/lib/dates';
import { skipEmptyStart } from '@/lib/utils';
import reportsRoutes from '@/routes/reports';
import type { Aging, AgingKey, ClientSales, MonthRow, ReportSummary, TaxRow } from '@/types/reports';

const props = defineProps<{
    range: { from: string; to: string; preset: string };
    currency: string;
    currencies: string[];
    summary: ReportSummary;
    tax: TaxRow[];
    aging: Aging;
    clients: ClientSales[];
    monthly: MonthRow[];
    taxNumber: string | null;
}>();

const presets = [
    { value: 'month', label: 'This month' },
    { value: 'last_month', label: 'Last month' },
    { value: 'quarter', label: 'This quarter' },
    { value: 'last_quarter', label: 'Last quarter' },
    { value: 'year', label: 'This year' },
    { value: 'last_year', label: 'Last year' },
    { value: 'custom', label: 'Custom dates' },
];
const f = reactive({ preset: props.range.preset, from: props.range.from, to: props.range.to, currency: props.currency });
const query = computed(() => ({
    preset: f.preset,
    ...(f.preset === 'custom' && { from: f.from, to: f.to }),
    ...(props.currencies.length > 1 && { currency: f.currency }),
}));
watch(
    () => [f.preset, f.from, f.to, f.currency],
    () => {
        if (f.preset === 'custom' && !(f.from && f.to)) return;
        router.get(reportsRoutes.index().url, query.value, { preserveState: true, preserveScroll: true, replace: true });
    },
);
const csv = (report: string) => reportsRoutes.export({ report }, { query: query.value }).url;

const downloads = { invoices: 'Invoices', payments: 'Payments', tax: 'Tax summary', aging: 'Who owes what', clients: 'Sales by client' };
const months = computed(() => skipEmptyStart(props.monthly, (m) => m.invoiced + m.collected));

const money = (v: number) => formatMoney(v, props.currency);
const maxMonth = computed(() => Math.max(1, ...props.monthly.flatMap((m) => [m.invoiced, m.collected])));
const agingLabels: Record<AgingKey, string> = {
    current: 'Not due yet',
    d30: '1–30 days late',
    d60: '31–60 days late',
    d90: '61–90 days late',
    over: 'Over 90 days late',
};
const agingColors: Record<AgingKey, string> = {
    current: 'var(--accent)',
    d30: 'var(--primary)',
    d60: 'var(--late-soft)',
    d90: 'var(--late)',
    over: 'var(--destructive)',
};
const agingTotal = computed(() => Object.values(props.aging.buckets).reduce((s: number, v) => s + v, 0));
const taxTotal = computed(() => props.tax.reduce((s, t) => s + t.amount, 0));
</script>

<template>
    <AuthenticatedLayout title="Reports" :subtitle="`${formatDate(range.from)} – ${formatDate(range.to)}`">
        <template #actions>
            <SelectField v-model="f.preset" class="w-44" aria-label="Period"
                ><option v-for="p in presets" :key="p.value" :value="p.value">{{ p.label }}</option></SelectField
            >
            <DropdownMenuRoot>
                <DropdownMenuTrigger class="btn-secondary" data-test="download-menu"
                    ><Download class="ic" />Download<ChevronDown class="ic text-muted-foreground"
                /></DropdownMenuTrigger>
                <DropdownMenuPortal>
                    <DropdownMenuContent align="end" :side-offset="6" class="menu pop w-60">
                        <p class="px-3 pt-2 pb-1 text-xs text-muted-foreground">Spreadsheets for this period, for Excel or your accountant</p>
                        <DropdownMenuItem v-for="(label, report) in downloads" :key="report" as-child
                            ><a :href="csv(report)" class="menu-i">{{ label }}</a></DropdownMenuItem
                        >
                    </DropdownMenuContent>
                </DropdownMenuPortal>
            </DropdownMenuRoot>
        </template>

        <div v-if="f.preset === 'custom'" class="rise mb-6 flex flex-wrap items-end gap-3" style="--i: 1">
            <label class="grid gap-1 text-sm"
                ><span class="text-muted-foreground">From</span><input v-model="f.from" type="date" class="field"
            /></label>
            <label class="grid gap-1 text-sm"><span class="text-muted-foreground">To</span><input v-model="f.to" type="date" class="field" /></label>
        </div>

        <!-- One currency at a time: they're never added together -->
        <div v-if="currencies.length > 1" class="seg rise mb-6 w-fit" role="group" aria-label="Currency" data-test="currency">
            <button
                v-for="c in currencies"
                :key="c"
                type="button"
                :aria-pressed="currency === c"
                :class="{ on: currency === c }"
                @click="f.currency = c"
            >
                {{ c }}
            </button>
        </div>

        <!-- Summary -->
        <div class="rise grid grid-cols-2 gap-3 md:gap-4 xl:grid-cols-4" style="--i: 1">
            <div class="panel">
                <div class="tile-top text-sm text-muted-foreground">
                    Invoiced<span class="tile-ic"><Receipt class="ic" /></span>
                </div>
                <div class="num tile-num [overflow-wrap:anywhere]">{{ money(summary.invoiced) }}</div>
                <div class="text-xs text-muted-foreground">{{ summary.invoiced_count }} invoices issued</div>
            </div>
            <div class="panel">
                <div class="tile-top text-sm text-muted-foreground">
                    Collected<span class="tile-ic"><Wallet class="ic" /></span>
                </div>
                <div class="num tile-num [overflow-wrap:anywhere]">{{ money(summary.collected) }}</div>
                <div class="text-xs text-muted-foreground">{{ summary.payments_count }} payments received</div>
            </div>
            <div class="panel">
                <div class="tile-top text-sm text-muted-foreground">
                    Tax charged<span class="tile-ic"><FileSpreadsheet class="ic" /></span>
                </div>
                <div class="num tile-num [overflow-wrap:anywhere]">{{ money(summary.tax) }}</div>
                <div class="text-xs text-muted-foreground">on invoices issued in this period</div>
            </div>
            <div class="panel">
                <div class="tile-top text-sm text-muted-foreground">
                    Owed now<span class="tile-ic"><Hourglass class="ic" /></span>
                </div>
                <div class="num tile-num [overflow-wrap:anywhere]">{{ money(summary.outstanding) }}</div>
                <div class="text-xs text-muted-foreground">across all open {{ currencies.length > 1 ? `${currency} ` : '' }}invoices</div>
            </div>
        </div>

        <div class="mt-6 grid grid-cols-1 gap-stack xl:grid-cols-2">
            <!-- By month -->
            <section class="panel rise" style="--i: 2" aria-labelledby="h-month">
                <div class="keep-line mb-4 flex items-center justify-between gap-3">
                    <h2 id="h-month" class="ct"><ChartColumn aria-hidden="true" />Month by month</h2>
                    <div class="flex gap-3 text-xs text-muted-foreground">
                        <span class="flex items-center gap-2"><i class="h-2 w-2 rounded-sm bg-primary/35"></i>Invoiced</span
                        ><span class="flex items-center gap-2"><i class="h-2 w-2 rounded-sm" style="background: var(--money-in)"></i>Collected</span>
                    </div>
                </div>
                <div
                    class="flex h-48 items-end gap-1 overflow-x-auto border-b border-border pb-px sm:gap-2"
                    role="img"
                    :aria-label="`Monthly invoiced and collected, ${months.length} months`"
                >
                    <div
                        v-for="m in months"
                        :key="m.label"
                        class="flex min-w-4 flex-1 flex-col items-center gap-1"
                        :title="`${m.label}: invoiced ${money(m.invoiced)}, collected ${money(m.collected)}`"
                    >
                        <div class="flex h-40 w-full items-end justify-center gap-1">
                            <div class="w-1/2 max-w-4 rounded-t-sm bg-primary/35" :style="{ height: (m.invoiced / maxMonth) * 100 + '%' }"></div>
                            <div
                                class="w-1/2 max-w-4 rounded-t-sm"
                                :style="{ height: (m.collected / maxMonth) * 100 + '%', background: 'var(--money-in)' }"
                            ></div>
                        </div>
                    </div>
                </div>
                <div class="mt-2 flex gap-1 text-xs text-muted-foreground sm:gap-2">
                    <span v-for="m in months" :key="m.label" class="min-w-4 flex-1 text-center max-sm:text-xs">{{ m.label }}</span>
                </div>
                <p class="mt-2 text-xs text-muted-foreground">Highest month {{ formatMoney(maxMonth, currency) }}.</p>
            </section>

            <!-- Tax -->
            <section class="panel rise p-0" style="--i: 3" aria-labelledby="h-tax">
                <div class="flex items-center justify-between gap-3 p-6 pb-3">
                    <div>
                        <h2 id="h-tax" class="ct"><Percent aria-hidden="true" />Sales tax collected</h2>
                        <p class="text-xs text-muted-foreground">
                            For your GST/HST return<template v-if="taxNumber"> · {{ taxNumber }}</template>
                        </p>
                    </div>
                    <a :href="csv('tax')" class="btn-secondary btn-sm"><Download class="ic" />CSV</a>
                </div>
                <table class="w-full text-sm">
                    <thead class="bg-muted/60 text-left text-xs text-muted-foreground">
                        <tr>
                            <th class="py-2 pr-2 pl-6 font-medium">Tax</th>
                            <th class="px-2 py-2 text-right font-medium">Taxable sales</th>
                            <th class="py-2 pr-6 pl-2 text-right font-medium">Collected</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="t in tax" :key="t.name + t.rate">
                            <td class="py-3 pr-2 pl-6">
                                {{ t.name }} <span class="text-muted-foreground">{{ t.rate }}%</span>
                            </td>
                            <td class="num px-2 py-3 text-right">{{ money(t.taxable) }}</td>
                            <td class="num py-3 pr-6 pl-2 text-right font-medium">{{ money(t.amount) }}</td>
                        </tr>
                        <tr v-if="!tax.length">
                            <td colspan="3" class="px-6 py-8 text-center text-muted-foreground">No tax charged in this period.</td>
                        </tr>
                    </tbody>
                    <tfoot v-if="tax.length">
                        <tr class="border-t border-border font-semibold">
                            <td class="py-3 pl-6" colspan="2">Total</td>
                            <td class="num py-3 pr-6 text-right">{{ money(taxTotal) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </section>

            <!-- Aging -->
            <section class="panel rise p-0" style="--i: 4" aria-labelledby="h-aging">
                <div class="flex items-center justify-between gap-3 p-6 pb-3">
                    <div>
                        <h2 id="h-aging" class="ct"><Hourglass aria-hidden="true" />Who owes what</h2>
                        <p class="text-xs text-muted-foreground">Open invoices today, by how late they are</p>
                    </div>
                    <a :href="csv('aging')" class="btn-secondary btn-sm"><Download class="ic" />CSV</a>
                </div>
                <div class="px-6 pb-4">
                    <div class="flex h-3 overflow-hidden rounded-full bg-muted">
                        <div
                            v-for="(v, k) in aging.buckets"
                            :key="k"
                            :style="{ width: agingTotal ? (v / agingTotal) * 100 + '%' : 0, background: agingColors[k] }"
                        ></div>
                    </div>
                    <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                        <div v-for="(v, k) in aging.buckets" :key="k" class="flex items-center justify-between gap-2">
                            <dt class="flex items-center gap-2 text-muted-foreground">
                                <i class="h-2 w-2 rounded-full" :style="{ background: agingColors[k] }"></i>{{ agingLabels[k] }}
                            </dt>
                            <dd class="num font-medium" :class="!v && 'text-muted-foreground'">{{ money(v) }}</dd>
                        </div>
                    </dl>
                </div>
                <ul class="text-sm">
                    <li v-for="c in aging.clients.slice(0, 6)" :key="c.id" class="flex items-center justify-between gap-3 px-6 py-3">
                        <span class="truncate">{{ c.name }}</span>
                        <span class="num shrink-0 font-medium" :class="c.total - c.buckets.current > 0 && 'text-overdue-fg'">{{
                            money(c.total)
                        }}</span>
                    </li>
                    <li v-if="!aging.clients.length" class="px-6 py-8 text-center text-muted-foreground">Nobody owes you anything right now.</li>
                </ul>
            </section>

            <!-- Clients -->
            <section class="panel rise p-0" style="--i: 5" aria-labelledby="h-clients">
                <div class="flex items-center justify-between gap-3 p-6 pb-3">
                    <h2 id="h-clients" class="ct"><Users aria-hidden="true" />Sales by client</h2>
                    <a :href="csv('clients')" class="btn-secondary btn-sm"><Download class="ic" />CSV</a>
                </div>
                <table class="w-full text-sm">
                    <thead class="bg-muted/60 text-left text-xs text-muted-foreground">
                        <tr>
                            <th class="py-2 pr-2 pl-6 font-medium">Client</th>
                            <th class="px-2 py-2 text-right font-medium">Invoiced</th>
                            <th class="py-2 pr-6 pl-2 text-right font-medium">Collected</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="c in clients" :key="c.id">
                            <td class="py-3 pr-2 pl-6 sm:max-w-48 sm:truncate">
                                {{ c.name }} <span class="text-xs text-muted-foreground">· {{ c.count }}</span>
                            </td>
                            <td class="num px-2 py-3 text-right">{{ money(c.invoiced) }}</td>
                            <td class="num py-3 pr-6 pl-2 text-right font-medium">{{ money(c.collected) }}</td>
                        </tr>
                        <tr v-if="!clients.length">
                            <td colspan="3" class="px-6 py-8 text-center text-muted-foreground">No invoices in this period.</td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
