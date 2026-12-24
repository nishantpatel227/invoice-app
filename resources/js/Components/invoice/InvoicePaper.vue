<script setup lang="ts">
import { computed } from 'vue';
import { formatMoney } from '@/lib/money';
import { formatDate } from '@/lib/dates';
import { quantityLabels, statusLabels } from '@/lib/status';
import { num } from '@/lib/totals';
import type { Business, Client, TaxCodes, Totals } from '@/types';
import type { PaperInvoice } from '@/types/documents';

// What the client sees: the editor preview, the invoice page and the portal. Always light, like the PDF.
const props = withDefaults(
    defineProps<{
        invoice: PaperInvoice;
        client?: Client | null;
        totals: Totals;
        currency?: string;
        business?: Business | null;
        kind?: string;
        taxCodes?: TaxCodes;
        payments?: { id?: number; amount: number | string; paid_at?: string | null }[];
        status?: string | null;
        hideStatus?: boolean;
    }>(),
    {
        client: null,
        currency: 'CAD',
        business: null,
        kind: 'invoice',
        taxCodes: () => ({}),
        payments: () => [],
        status: null,
    },
);

const isEstimate = computed(() => props.kind === 'estimate');
const paid = computed(() => props.payments.reduce((s, p) => s + num(p.amount), 0));
const balance = computed(() => Math.max(0, Math.round((props.totals.total - paid.value) * 100) / 100));
const hasLineTax = computed(() => props.invoice.items?.some((i) => i.tax_code && i.tax_code !== 'none'));
const taxShort = (code?: string | null) => (code && code !== 'none' && props.taxCodes[code]?.label.split(' (')[0]) || '—';
const businessName = computed(() => props.business?.name || props.invoice.from_name || 'Your business');
// First line of a description is the title, the rest is detail, as on the PDF
const lines = (text?: string | null) => (text ?? '').trim().split(/\r?\n/);
const initials = computed(() =>
    businessName.value
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((w) => [...w][0]?.toUpperCase())
        .join(''),
);
const address = (c?: Client | null) =>
    [
        c?.billing_address_line1,
        c?.billing_address_line2,
        [c?.billing_city, c?.billing_state, c?.billing_postal_code].filter(Boolean).join(' '),
        c?.billing_country,
    ]
        .filter(Boolean)
        .join('\n');
const contact = computed(() => [props.business?.email, props.business?.phone, props.business?.website].filter(Boolean));
</script>

<template>
    <div
        class="@container relative overflow-hidden rounded-xl border border-slate-200 bg-white p-4 text-[12px] leading-relaxed text-slate-700 sm:p-6"
        style="box-shadow: var(--shadow-md); color-scheme: light"
    >
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <img v-if="business?.logo_url" :src="business.logo_url" :alt="businessName" class="mb-3 max-h-12 max-w-40 object-contain" />
                <div
                    v-else
                    class="mb-3 grid h-10 w-10 place-items-center rounded-[10px] bg-[#2b59c3] text-sm font-bold text-white"
                    aria-hidden="true"
                >
                    {{ initials }}
                </div>
                <div class="text-sm font-bold text-slate-900">{{ businessName }}</div>
                <div v-if="business" class="text-[11px] text-slate-500">
                    <div v-for="line in business.address" :key="line">{{ line }}</div>
                    <div v-if="contact.length">{{ contact.join(' · ') }}</div>
                    <div v-if="business.tax_number">{{ business.tax_label || 'GST/HST' }} {{ business.tax_number }}</div>
                </div>
            </div>
            <div class="shrink-0 text-right">
                <div class="text-[28px] leading-none font-bold tracking-tight text-slate-900">{{ isEstimate ? 'Estimate' : 'Invoice' }}</div>
                <div class="num mt-1.5 text-slate-500">#{{ invoice.invoice_number }}</div>
                <span v-if="!hideStatus" class="badge mt-2 bg-slate-100 text-slate-600">{{ statusLabels[status ?? invoice.status] ?? 'Draft' }}</span>
            </div>
        </div>

        <div
            class="mt-6 grid grid-cols-2 items-start gap-x-3 gap-y-4 border-y border-slate-200 bg-slate-50 p-3 @sm:grid-cols-[minmax(0,1.3fr)_auto_auto_minmax(0,1.4fr)]"
        >
            <div class="min-w-0 @max-sm:col-span-2">
                <div class="text-[10px] font-medium text-slate-600">{{ isEstimate ? 'For' : 'Bill to' }}</div>
                <div class="font-semibold text-slate-900">{{ (client?.name ?? invoice.to_name) || '—' }}</div>
                <div class="whitespace-pre-line text-slate-500">{{ client ? address(client) : invoice.to_address }}</div>
                <template v-if="invoice.ship_to"
                    ><div class="mt-1.5 text-[10px] font-medium text-slate-600">Ship to</div>
                    <div class="whitespace-pre-line text-slate-500">{{ invoice.ship_to }}</div></template
                >
            </div>
            <div>
                <div class="text-[10px] font-medium text-slate-600">Issued</div>
                <div class="text-slate-900">{{ formatDate(invoice.date) }}</div>
                <div class="mt-1.5 text-[10px] font-medium text-slate-600">{{ isEstimate ? 'Valid until' : 'Due' }}</div>
                <div class="text-slate-900">{{ formatDate(isEstimate ? invoice.valid_until : invoice.due_date) }}</div>
            </div>
            <div class="min-w-0">
                <template v-if="!isEstimate"
                    ><div class="text-[10px] font-medium text-slate-600">Terms</div>
                    <div class="mb-1.5 text-slate-900">{{ invoice.payment_terms || '—' }}</div></template
                >
                <template v-if="invoice.po_number"
                    ><div class="text-[10px] font-medium text-slate-600">PO number</div>
                    <div class="break-words text-slate-900">{{ invoice.po_number }}</div></template
                >
            </div>
            <div class="rounded-lg bg-[#2b59c3] px-3 py-2.5 text-white @max-sm:col-span-2">
                <div class="flex justify-between gap-2 text-[10px] font-medium text-[#eaf0fd]">
                    <span>{{ isEstimate ? 'Estimate total' : 'Amount due' }}</span><span class="font-semibold">{{ currency }}</span>
                </div>
                <div class="num text-lg leading-tight font-bold break-all">{{ formatMoney(isEstimate ? totals.total : balance, currency) }}</div>
                <div v-if="!isEstimate && invoice.due_date && (balance > 0 || !paid)" class="text-[11px] text-[#dfe8fb]">
                    Due {{ formatDate(invoice.due_date) }}
                </div>
            </div>
        </div>

        <!-- Very large amounts scroll here instead of widening the page on a phone -->
        <div class="mt-5 overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="bg-[#e3edfd] text-left text-[11px] text-[#1d3a8a]">
                        <th class="rounded-l-md py-2 pl-2 font-semibold @sm:pl-3">Description</th>
                        <th class="py-2 text-right font-semibold">{{ quantityLabels[invoice.quantity_label ?? 'qty'] ?? 'Qty' }}</th>
                        <th class="py-2 text-right font-semibold">Rate</th>
                        <th v-if="hasLineTax" class="py-2 pl-3 text-right font-semibold">Tax</th>
                        <th class="rounded-r-md py-2 pr-2 text-right font-semibold @sm:pr-3">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="(item, i) in invoice.items" :key="i" class="align-top">
                        <td class="py-2.5 pr-1 pl-2 @sm:pl-3">
                            <div class="font-semibold text-slate-900">{{ lines(item.description)[0] || '—' }}</div>
                            <div v-if="lines(item.description).length > 1" class="text-[11px] whitespace-pre-line text-slate-500">
                                {{ lines(item.description).slice(1).join('\n') }}
                            </div>
                        </td>
                        <td class="num py-2.5 pl-2 text-right @sm:pl-3">{{ item.quantity }}</td>
                        <td class="num py-2.5 pl-2 text-right whitespace-nowrap @sm:pl-3">{{ formatMoney(item.rate, currency) }}</td>
                        <td v-if="hasLineTax" class="py-2.5 pl-2 text-right whitespace-nowrap text-slate-500 @sm:pl-3">
                            {{ taxShort(item.tax_code) }}
                        </td>
                        <td class="num py-2.5 pr-2 pl-2 text-right font-medium whitespace-nowrap text-slate-900 @sm:pr-3 @sm:pl-3">
                            {{ formatMoney(num(item.quantity) * num(item.rate), currency) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="num mt-4 ml-auto grid w-60 max-w-full gap-1 px-3">
            <div class="flex justify-between">
                <span class="text-slate-500">Subtotal</span><span>{{ formatMoney(totals.subtotal, currency) }}</span>
            </div>
            <div v-if="totals.discount" class="flex justify-between">
                <span class="text-slate-500"
                    >Discount<template v-if="invoice.discount_type !== 'amount' && num(invoice.discount) > 0">
                        ({{ num(invoice.discount) }}%)</template
                    ></span
                ><span>−{{ formatMoney(totals.discount, currency) }}</span>
            </div>
            <div v-for="t in totals.taxes" :key="t.label" class="flex justify-between">
                <span class="text-slate-500">{{ t.label }}</span><span>{{ formatMoney(t.amount, currency) }}</span>
            </div>
            <div v-if="totals.shipping" class="flex justify-between">
                <span class="text-slate-500">Shipping</span><span>{{ formatMoney(totals.shipping, currency) }}</span>
            </div>
            <div class="mt-1 flex justify-between border-t border-slate-200 pt-1.5 text-sm font-semibold text-slate-900">
                <span>Total</span><span>{{ formatMoney(totals.total, currency) }}</span>
            </div>
            <template v-if="!isEstimate && payments.length">
                <div v-for="(p, i) in payments" :key="p.id ?? i" class="flex justify-between text-slate-500">
                    <span>{{ p.paid_at ? `Paid ${formatDate(p.paid_at)}` : 'Amount paid' }}</span><span>−{{ formatMoney(p.amount, currency) }}</span>
                </div>
                <div class="-mx-3 mt-1.5 flex justify-between rounded-lg bg-[#e3edfd] px-3 py-2 text-sm font-bold text-[#1d3a8a]">
                    <span>Balance due</span><span>{{ formatMoney(balance, currency) }}</span>
                </div>
            </template>
        </div>

        <div v-if="invoice.notes || invoice.terms" class="mt-5 grid grid-cols-2 gap-4 border-t border-slate-200 pt-3 text-slate-500">
            <div v-if="invoice.notes">
                <div class="text-[10px] font-medium text-slate-600">Notes</div>
                <div class="whitespace-pre-line">{{ invoice.notes }}</div>
            </div>
            <div v-if="invoice.terms">
                <div class="text-[10px] font-medium text-slate-600">{{ isEstimate ? 'Terms' : 'Payment details' }}</div>
                <div class="whitespace-pre-line">{{ invoice.terms }}</div>
            </div>
        </div>
    </div>
</template>
