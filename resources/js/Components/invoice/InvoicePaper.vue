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
const taxShort = (code?: string | null) => (code && code !== 'none' ? props.taxCodes[code]?.parts?.map(([n]) => n).join('+') : '');
const businessName = computed(() => props.business?.name || props.invoice.from_name || 'Your business');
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
        class="rounded-xl border border-slate-200 bg-white p-6 text-[12px] leading-relaxed text-slate-700"
        style="box-shadow: var(--shadow-md); color-scheme: light"
    >
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <img v-if="business?.logo_url" :src="business.logo_url" :alt="businessName" class="mb-2 max-h-12 max-w-40 object-contain" />
                <div class="text-[12px] font-semibold text-slate-900">{{ businessName }}</div>
                <div v-if="business" class="text-[11px] text-slate-500">
                    <div v-for="line in business.address" :key="line">{{ line }}</div>
                    <div v-if="contact.length">{{ contact.join(' · ') }}</div>
                    <div v-if="business.tax_number">{{ business.tax_label || 'GST/HST' }} {{ business.tax_number }}</div>
                </div>
            </div>
            <div class="shrink-0 text-right">
                <div class="text-2xl font-semibold text-slate-900">{{ isEstimate ? 'Estimate' : 'Invoice' }}</div>
                <div class="num text-slate-500">{{ invoice.invoice_number }}</div>
                <span v-if="!hideStatus" class="badge mt-2 bg-slate-100 text-slate-600">{{ statusLabels[status ?? invoice.status] ?? 'Draft' }}</span>
            </div>
        </div>

        <div class="mt-5 grid grid-cols-3 gap-3 border-y border-slate-200 py-3">
            <div class="min-w-0">
                <div class="text-[10px] font-medium text-slate-600">{{ isEstimate ? 'For' : 'Bill to' }}</div>
                <div class="font-medium text-slate-900">{{ client?.name ?? invoice.to_name ?? '—' }}</div>
                <div class="whitespace-pre-line text-slate-500">{{ client ? address(client) : invoice.to_address }}</div>
                <template v-if="invoice.ship_to"
                    ><div class="mt-1.5 text-[10px] font-medium text-slate-600">Ship to</div>
                    <div class="whitespace-pre-line text-slate-500">{{ invoice.ship_to }}</div></template
                >
            </div>
            <div>
                <div class="text-[10px] font-medium text-slate-600">Issued</div>
                <div>{{ formatDate(invoice.date) }}</div>
                <template v-if="isEstimate"
                    ><div class="mt-1.5 text-[10px] font-medium text-slate-600">Valid until</div>
                    <div>{{ formatDate(invoice.valid_until) }}</div></template
                >
                <template v-else
                    ><div class="mt-1.5 text-[10px] font-medium text-slate-600">Due</div>
                    <div>{{ formatDate(invoice.due_date) }}</div>
                    <div v-if="invoice.payment_terms" class="text-[10px] text-slate-500">{{ invoice.payment_terms }}</div></template
                >
            </div>
            <div class="text-right">
                <div class="text-[10px] font-medium text-slate-600">{{ isEstimate ? 'Total' : 'Amount due' }}</div>
                <div class="num text-lg font-semibold break-all text-slate-900">{{ formatMoney(isEstimate ? totals.total : balance, currency) }}</div>
                <template v-if="invoice.po_number"
                    ><div class="mt-1 text-[10px] font-medium text-slate-600">PO</div>
                    <div>{{ invoice.po_number }}</div></template
                >
            </div>
        </div>

        <!-- Very large amounts scroll here instead of widening the page on a phone -->
        <div class="mt-3 overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="text-left text-[10px] text-slate-600">
                        <th class="py-1.5 font-medium">Item</th>
                        <th class="py-1.5 text-right font-medium">{{ quantityLabels[invoice.quantity_label ?? 'qty'] ?? 'Qty' }}</th>
                        <th class="py-1.5 text-right font-medium">Rate</th>
                        <th v-if="hasLineTax" class="py-1.5 pl-3 text-right font-medium">Tax</th>
                        <th class="py-1.5 text-right font-medium">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="(item, i) in invoice.items" :key="i" class="align-top">
                        <td class="py-1.5 pr-2 whitespace-pre-line">{{ item.description || '—' }}</td>
                        <td class="num py-1.5 pl-3 text-right">{{ item.quantity }}</td>
                        <td class="num py-1.5 pl-3 text-right whitespace-nowrap">{{ formatMoney(item.rate, currency) }}</td>
                        <td v-if="hasLineTax" class="py-1.5 pl-3 text-right text-[10px] whitespace-nowrap text-slate-500">
                            {{ taxShort(item.tax_code) }}
                        </td>
                        <td class="num py-1.5 pl-3 text-right whitespace-nowrap">{{ formatMoney(num(item.quantity) * num(item.rate), currency) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="num mt-3 ml-auto grid w-60 gap-1">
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
                <div class="flex justify-between border-t border-slate-200 pt-1.5 text-sm font-semibold text-slate-900">
                    <span>Balance due</span><span>{{ formatMoney(balance, currency) }}</span>
                </div>
            </template>
        </div>

        <div v-if="invoice.notes || invoice.terms" class="mt-5 grid grid-cols-2 gap-4 border-t border-slate-200 pt-3 text-slate-500">
            <div>
                <div class="text-[10px] font-medium text-slate-600">Notes</div>
                <div class="whitespace-pre-line">{{ invoice.notes }}</div>
            </div>
            <div>
                <div class="text-[10px] font-medium text-slate-600">Terms</div>
                <div class="whitespace-pre-line">{{ invoice.terms }}</div>
            </div>
        </div>
    </div>
</template>
