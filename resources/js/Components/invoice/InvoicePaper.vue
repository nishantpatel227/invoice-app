<script setup lang="ts">
import { computed } from 'vue';
import { formatMoney } from '@/lib/money';
import { formatDate, today } from '@/lib/dates';
import { quantityLabels, statusLabels } from '@/lib/status';
import { initials } from '@/lib/utils';
import { depositDue, num } from '@/lib/totals';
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
        /** The sheet is the page (the client's view): its "Invoice" title is the page's h1 (#150) */
        pageTitle?: boolean;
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
// Same rule as the PDF: a paid invoice's box reads "Paid in full" with the total, and no "Balance due $0.00" row (#111)
const paidInFull = computed(() => !isEstimate.value && (props.status ?? props.invoice.status) === 'paid');
const paid = computed(() => props.payments.reduce((s, p) => s + num(p.amount), 0));
const balance = computed(() => Math.max(0, Math.round((props.totals.total - paid.value) * 100) / 100));
// A saved invoice brings the server's figure; the editor works it out as you type
const deposit = computed(() =>
    isEstimate.value ? 0 : (props.invoice.deposit_due ?? depositDue(props.invoice, props.totals.total - (props.totals.lateFee ?? 0), today())),
);
// Tax on each line only when the lines differ (GST on some, none on others, or two rates); one tax for the whole invoice
// shows once, in the totals (#183). The PDF follows the same rule.
const hasLineTax = computed(
    () => new Set((props.invoice.items ?? []).map((i) => (i.tax_code && i.tax_code !== 'none' ? i.tax_code : 'none'))).size > 1,
);
const taxShort = (code?: string | null) => (code && code !== 'none' && props.taxCodes[code]?.label.split(' (')[0]) || '—';
const businessName = computed(() => props.business?.name || props.invoice.from_name || 'Your business');
// First line of a description is the title, the rest is detail, as on the PDF
const lines = (text?: string | null) => (text ?? '').trim().split(/\r?\n/);
const address = (c?: Client | null) =>
    [
        c?.billing_address_line1,
        c?.billing_address_line2,
        [c?.billing_city, c?.billing_state, c?.billing_postal_code].filter(Boolean).join(' '),
        c?.billing_country,
    ]
        .filter(Boolean)
        .join('\n');
// Empty dates and terms are left out. With no terms or PO number, the end date takes their column, as on the PDF.
const endDate = computed(() => (isEstimate.value ? props.invoice.valid_until : props.invoice.due_date));
const endLabel = computed(() => (isEstimate.value ? 'Valid until' : 'Due'));
const terms = computed(() => (isEstimate.value ? '' : props.invoice.payment_terms));
const hasDetails = computed(() => !!terms.value || !!props.invoice.po_number);
// "2 hours × $150.00" under each line on a narrow sheet; plain "2 × $150.00" for quantities
const unitWord = computed(() => ({ hours: 'hrs', days: 'days' })[props.invoice.quantity_label as string] ?? '');
const contact = computed(() => [props.business?.email, props.business?.phone, props.business?.website].filter(Boolean));
</script>

<template>
    <div
        data-paper
        class="@container relative overflow-hidden rounded-md border border-paper-line bg-white p-(--pad) text-xs leading-relaxed text-paper-text [--pad:1rem] sm:[--pad:1.5rem]"
        style="box-shadow: var(--shadow-md); color-scheme: light"
    >
        <div class="grid grid-cols-2 items-start gap-3 @lg:grid-cols-3">
            <div class="min-w-0 @lg:col-span-2">
                <img v-if="business?.logo_url" :src="business.logo_url" :alt="businessName" class="mb-3 max-h-12 max-w-40 object-contain" />
                <div v-else class="mb-3 grid h-11 w-11 place-items-center rounded-md bg-navy text-sm font-bold text-white" aria-hidden="true">
                    {{ initials(businessName) }}
                </div>
                <div class="text-sm font-bold text-paper-ink">{{ businessName }}</div>
                <div v-if="business" class="text-xs">
                    <div v-for="line in business.address" :key="line">{{ line }}</div>
                    <!-- One per line on a narrow sheet; one line with separators when there's room (#131) -->
                    <div v-if="contact.length" class="flex flex-col @md:flex-row @md:flex-wrap" data-test="contact">
                        <span v-for="(c, i) in contact" :key="i"
                            >{{ c }}<span v-if="i < contact.length - 1" class="hidden @md:inline" aria-hidden="true">&nbsp;·&nbsp;</span></span
                        >
                    </div>
                    <div v-if="business.tax_number">{{ business.tax_label || 'GST/HST' }} {{ business.tax_number }}</div>
                </div>
            </div>
            <div class="min-w-0 text-right">
                <component :is="pageTitle ? 'h1' : 'div'" class="text-3xl leading-none font-bold tracking-tight text-paper-ink">{{
                    isEstimate ? 'Estimate' : 'Invoice'
                }}</component>
                <div class="num mt-1.5">{{ invoice.invoice_number }}</div>
                <span v-if="!hideStatus" class="badge mt-2" :class="`b-${status ?? invoice.status ?? 'draft'}`">{{
                    statusLabels[status ?? invoice.status] ?? 'Draft'
                }}</span>
            </div>
        </div>

        <div
            class="-mx-(--pad) mt-6 grid grid-cols-2 items-start gap-x-3 gap-y-4 border-y border-paper-line bg-paper-soft px-(--pad) py-3.5 @lg:grid-cols-[2fr_1fr_1fr_2fr] @lg:*:min-w-0"
        >
            <div class="min-w-0 @max-lg:col-span-2">
                <div class="font-semibold text-paper-ink">{{ isEstimate ? 'For' : 'Bill to' }}</div>
                <div class="text-paper-text">{{ (client?.name ?? invoice.to_name) || '—' }}</div>
                <div class="whitespace-pre-line">{{ client ? address(client) : invoice.to_address }}</div>
                <template v-if="invoice.ship_to"
                    ><div class="mt-1.5 font-semibold text-paper-ink">Ship to</div>
                    <div class="whitespace-pre-line">{{ invoice.ship_to }}</div></template
                >
            </div>
            <div>
                <div class="font-semibold text-paper-ink">Issued</div>
                <div>{{ formatDate(invoice.date) }}</div>
                <template v-if="endDate && hasDetails"
                    ><div class="mt-1.5 font-semibold text-paper-ink">{{ endLabel }}</div>
                    <div>{{ formatDate(endDate) }}</div></template
                >
            </div>
            <div class="min-w-0">
                <template v-if="endDate && !hasDetails"
                    ><div class="font-semibold text-paper-ink">{{ endLabel }}</div>
                    <div>{{ formatDate(endDate) }}</div></template
                >
                <template v-if="terms"
                    ><div class="font-semibold text-paper-ink">Terms</div>
                    <div class="mb-1.5">{{ terms }}</div></template
                >
                <template v-if="invoice.po_number"
                    ><div class="font-semibold text-paper-ink">PO number</div>
                    <div class="break-words">{{ invoice.po_number }}</div></template
                >
            </div>
            <div class="rounded-md bg-navy px-3 py-2.5 text-white @max-lg:col-span-2">
                <div class="flex justify-between gap-2 font-semibold">
                    <span>{{ isEstimate ? 'Estimate total' : paidInFull ? 'Paid in full' : deposit ? 'Deposit due now' : 'Amount due' }}</span><span
                        class="font-semibold"
                        >{{ currency }}</span
                    >
                </div>
                <div class="num text-lg leading-tight font-bold break-all">
                    {{ formatMoney(isEstimate || paidInFull ? totals.total : deposit || balance, currency) }}
                </div>
                <div v-if="deposit && !paidInFull" class="text-xs text-on-navy-text">
                    Balance {{ formatMoney(balance - deposit, currency) }} due {{ invoice.due_date ? formatDate(invoice.due_date) : 'later' }}
                </div>
            </div>
        </div>

        <!-- Very large amounts scroll here instead of widening the page on a phone -->
        <div class="mt-5 overflow-x-auto" tabindex="0" role="region" aria-label="Line items">
            <table class="w-full">
                <thead>
                    <!-- The shadow covers the pale seams between cells when the sheet is scaled -->
                    <tr class="bg-navy text-left text-white [&>th:not(:last-child)]:shadow-[1px_0_var(--navy)]">
                        <th class="rounded-l-sm py-2 pl-2 font-semibold @sm:pl-3">Description</th>
                        <!-- A narrow sheet (a phone) shows two columns; quantity, rate and tax move under the description (#131) -->
                        <th class="py-2 text-right font-semibold @max-md:hidden">{{ quantityLabels[invoice.quantity_label ?? 'qty'] ?? 'Qty' }}</th>
                        <th class="py-2 text-right font-semibold @max-md:hidden">Rate</th>
                        <th v-if="hasLineTax" class="py-2 pl-3 text-right font-semibold @max-md:hidden">Tax</th>
                        <th class="rounded-r-sm py-2 pr-2 text-right font-semibold @sm:pr-3">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-paper-total">
                    <tr v-for="(item, i) in invoice.items" :key="i" class="align-top">
                        <td class="py-2.5 pr-1 pl-2 @sm:pl-3">
                            <div>{{ lines(item.description)[0] || '—' }}</div>
                            <div v-if="lines(item.description).length > 1" class="text-xs whitespace-pre-line">
                                {{ lines(item.description).slice(1).join('\n') }}
                            </div>
                            <div class="num mt-0.5 text-paper-quiet @md:hidden" data-test="line-detail">
                                {{ item.quantity }}{{ unitWord && ` ${unitWord}` }} × {{ formatMoney(item.rate, currency)
                                }}<template v-if="hasLineTax && taxShort(item.tax_code)"> · {{ taxShort(item.tax_code) }}</template>
                            </div>
                        </td>
                        <td class="num py-2.5 pl-2 text-right @max-md:hidden @sm:pl-3">{{ item.quantity }}</td>
                        <td class="num py-2.5 pl-2 text-right whitespace-nowrap @max-md:hidden @sm:pl-3">{{ formatMoney(item.rate, currency) }}</td>
                        <td v-if="hasLineTax" class="py-2.5 pl-2 text-right whitespace-nowrap @max-md:hidden @sm:pl-3">
                            {{ taxShort(item.tax_code) }}
                        </td>
                        <td class="num py-2.5 pr-2 pl-2 text-right whitespace-nowrap @sm:pr-3 @sm:pl-3">
                            {{ formatMoney(num(item.quantity) * num(item.rate), currency) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="num mt-4 ml-auto grid w-60 max-w-full gap-1 pr-3 @lg:w-[calc(50%-6px)]">
            <div class="flex justify-between">
                <span class="font-semibold text-paper-ink">Subtotal</span><span>{{ formatMoney(totals.subtotal, currency) }}</span>
            </div>
            <div v-if="totals.discount" class="flex justify-between">
                <span class="font-semibold text-paper-ink"
                    >Discount<template v-if="invoice.discount_type !== 'amount' && num(invoice.discount) > 0">
                        ({{ num(invoice.discount) }}%)</template
                    ></span
                ><span>−{{ formatMoney(totals.discount, currency) }}</span>
            </div>
            <div v-for="t in totals.taxes" :key="t.label" class="flex justify-between">
                <span class="font-semibold text-paper-ink">{{ t.label }}</span><span>{{ formatMoney(t.amount, currency) }}</span>
            </div>
            <div v-if="totals.shipping" class="flex justify-between">
                <span class="font-semibold text-paper-ink">Shipping</span><span>{{ formatMoney(totals.shipping, currency) }}</span>
            </div>
            <div v-if="totals.lateFee" class="flex justify-between">
                <span class="font-semibold text-paper-ink">Late fee</span><span>{{ formatMoney(totals.lateFee, currency) }}</span>
            </div>
            <div class="mt-1 flex justify-between border-t border-paper-line pt-1.5 text-sm font-semibold text-paper-ink">
                <span>Total</span><span>{{ formatMoney(totals.total, currency) }}</span>
            </div>
            <template v-if="!isEstimate && payments.length">
                <div v-for="(p, i) in payments" :key="p.id ?? i" class="flex justify-between">
                    <span class="font-semibold text-paper-ink">{{ p.paid_at ? `Paid ${formatDate(p.paid_at)}` : 'Amount paid' }}</span><span
                        >−{{ formatMoney(p.amount, currency) }}</span
                    >
                </div>
                <div
                    v-if="!deposit && !paidInFull"
                    class="mt-1.5 -mr-3 flex justify-between rounded-md bg-paper-total px-3 py-2 text-sm font-bold text-paper-ink"
                >
                    <span>Balance due</span><span>{{ formatMoney(balance, currency) }}</span>
                </div>
            </template>
            <div v-if="deposit && !paidInFull" class="mt-1.5 -mr-3 rounded-md bg-paper-total px-3 py-2 text-paper-ink">
                <div class="flex justify-between text-sm font-bold">
                    <span>Deposit due now</span><span>{{ formatMoney(deposit, currency) }}</span>
                </div>
                <div class="flex justify-between">
                    <span>Balance due later</span><span>{{ formatMoney(balance - deposit, currency) }}</span>
                </div>
            </div>
        </div>

        <div v-if="invoice.notes || invoice.terms" class="mt-5 grid grid-cols-2 gap-3 border-t border-paper-line pt-3">
            <div v-if="invoice.notes">
                <div class="font-semibold text-paper-ink">Notes</div>
                <div class="whitespace-pre-line">{{ invoice.notes }}</div>
            </div>
            <div v-if="invoice.terms">
                <div class="font-semibold text-paper-ink">{{ isEstimate ? 'Terms' : 'Payment details' }}</div>
                <div class="whitespace-pre-line">{{ invoice.terms }}</div>
            </div>
        </div>
    </div>
</template>
