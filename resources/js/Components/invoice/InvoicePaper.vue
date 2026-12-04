<script setup>
import { formatMoney } from '@/lib/money';
import { formatDate } from '@/lib/dates';
import { statusLabels } from '@/lib/status';

// What the client sees. Always light, like the PDF.
defineProps({
    invoice: { type: Object, required: true }, // { from_name, invoice_number, date, due_date, terms_label, po_number, notes, terms, status, items[] }
    client: Object,
    totals: { type: Object, required: true }, // { subtotal, discount, tax, taxLabel, shipping, total }
    currency: { type: String, default: 'CAD' },
});

const address = (c) => [c?.billing_address_line1, c?.billing_address_line2, [c?.billing_city, c?.billing_state, c?.billing_postal_code].filter(Boolean).join(' '), c?.billing_country].filter(Boolean).join('\n');
</script>

<template>
    <div class="rounded-xl border border-slate-200 bg-white p-6 text-[12px] leading-relaxed text-slate-700" style="box-shadow: var(--shadow-md); color-scheme: light">
        <div class="flex items-start justify-between gap-4">
            <div>
                <div class="text-[11px] font-semibold tracking-wide text-slate-500">{{ invoice.from_name || 'Your business' }}</div>
                <div class="mt-3 text-2xl font-semibold text-slate-900">Invoice</div>
                <div class="num text-slate-500">{{ invoice.invoice_number }}</div>
            </div>
            <div class="text-right">
                <span class="badge bg-slate-100 text-slate-600">{{ statusLabels[invoice.status] ?? 'Draft' }}</span>
                <div class="mt-3 text-[11px] text-slate-500">Amount due</div>
                <div class="num text-lg font-semibold text-slate-900">{{ formatMoney(totals.total, currency) }}</div>
            </div>
        </div>
        <div class="mt-5 grid grid-cols-3 gap-3 border-y border-slate-200 py-3">
            <div class="min-w-0">
                <div class="text-[10px] font-medium text-slate-400">Bill to</div>
                <div class="font-medium text-slate-900">{{ client?.name ?? '—' }}</div>
                <div class="whitespace-pre-line text-slate-500">{{ address(client) }}</div>
            </div>
            <div>
                <div class="text-[10px] font-medium text-slate-400">Issued</div><div>{{ formatDate(invoice.date) }}</div>
                <div class="mt-1.5 text-[10px] font-medium text-slate-400">Due</div><div>{{ formatDate(invoice.due_date) }}</div>
            </div>
            <div>
                <div class="text-[10px] font-medium text-slate-400">Terms</div><div>{{ invoice.terms_label || '—' }}</div>
                <template v-if="invoice.po_number"><div class="mt-1.5 text-[10px] font-medium text-slate-400">PO</div><div>{{ invoice.po_number }}</div></template>
            </div>
        </div>
        <table class="mt-3 w-full">
            <thead><tr class="text-left text-[10px] text-slate-400"><th class="py-1.5 font-medium">Item</th><th class="py-1.5 text-right font-medium">Qty</th><th class="py-1.5 text-right font-medium">Rate</th><th class="py-1.5 text-right font-medium">Amount</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <tr v-for="(item, i) in invoice.items" :key="i" class="align-top">
                    <td class="py-1.5 pr-2 whitespace-pre-line">{{ item.description || '—' }}</td>
                    <td class="num py-1.5 pl-3 text-right">{{ item.quantity }}</td>
                    <td class="num py-1.5 pl-3 text-right whitespace-nowrap">{{ formatMoney(item.rate, currency) }}</td>
                    <td class="num py-1.5 pl-3 text-right whitespace-nowrap">{{ formatMoney((+item.quantity || 0) * (+item.rate || 0), currency) }}</td>
                </tr>
            </tbody>
        </table>
        <div class="num mt-3 ml-auto grid w-56 gap-1">
            <div class="flex justify-between"><span class="text-slate-500">Subtotal</span><span>{{ formatMoney(totals.subtotal, currency) }}</span></div>
            <div v-if="totals.discount" class="flex justify-between"><span class="text-slate-500">Discount</span><span>−{{ formatMoney(totals.discount, currency) }}</span></div>
            <div v-if="totals.tax" class="flex justify-between"><span class="text-slate-500">{{ totals.taxLabel }}</span><span>{{ formatMoney(totals.tax, currency) }}</span></div>
            <div v-if="totals.shipping" class="flex justify-between"><span class="text-slate-500">Shipping</span><span>{{ formatMoney(totals.shipping, currency) }}</span></div>
            <div class="mt-1 flex justify-between border-t border-slate-200 pt-1.5 text-sm font-semibold text-slate-900"><span>Total</span><span>{{ formatMoney(totals.total, currency) }}</span></div>
        </div>
        <div v-if="invoice.notes || invoice.terms" class="mt-5 grid grid-cols-2 gap-4 border-t border-slate-200 pt-3 text-slate-500">
            <div><div class="text-[10px] font-medium text-slate-400">Notes</div><div class="whitespace-pre-line">{{ invoice.notes }}</div></div>
            <div><div class="text-[10px] font-medium text-slate-400">Terms</div><div class="whitespace-pre-line">{{ invoice.terms }}</div></div>
        </div>
    </div>
</template>
