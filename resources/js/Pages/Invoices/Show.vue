<script setup lang="ts">
import { computed, ref } from 'vue';
import { Deferred, Link, router, usePage } from '@inertiajs/vue3';
import { DropdownMenuRoot, DropdownMenuTrigger, DropdownMenuPortal, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator } from 'reka-ui';
import {
    BellRing,
    CircleCheck,
    Download,
    CircleDollarSign,
    Ellipsis,
    FileText,
    History,
    Mail,
    Pencil,
    Plus,
    Repeat,
    Copy,
    Send,
    Trash2,
    Undo2,
    Wallet,
    X,
    Eye,
} from 'lucide-vue-next';
import ActivityTimeline from '@/Components/activity/ActivityTimeline.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InvoicePaper from '@/Components/invoice/InvoicePaper.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import CopyLink from '@/Components/documents/CopyLink.vue';
import StatusSteps from '@/Components/documents/StatusSteps.vue';
import SendDocumentModal from '@/Components/documents/SendDocumentModal.vue';
import RecordPaymentModal from '@/Components/documents/RecordPaymentModal.vue';
import AttachmentsPanel from '@/Components/documents/AttachmentsPanel.vue';
import LateFeeModal from '@/Components/documents/LateFeeModal.vue';
import RecurringModal from '@/Components/documents/RecurringModal.vue';
import { formatMoney } from '@/lib/money';
import { daysFromToday, formatDate } from '@/lib/dates';
import { useCan, usePlanFeature } from '@/lib/can';
import { openUpgrade } from '@/lib/plan';
import lateFeeRoutes from '@/routes/late-fee';
import clientsRoutes from '@/routes/clients';
import estimatesRoutes from '@/routes/estimates';
import invoicesRoutes from '@/routes/invoices';
import paymentsRoutes from '@/routes/payments';
import recurringRoutes from '@/routes/recurring';
import type {
    Business,
    EmailDefaults,
    HistoryEntry,
    Invoice,
    InvoiceFile,
    InvoiceStatus,
    Payment,
    RecurringSchedule,
    TaxCodes,
    TaxLine,
    Totals,
} from '@/types';

const can = useCan();
const props = defineProps<{
    invoice: Invoice;
    business: Business | null;
    payments: Payment[];
    attachments: InvoiceFile[];
    lateFeeSuggested: number;
    paymentMethods: Record<string, string>;
    portalUrl: string | null;
    payUrl: string | null;
    emailDefaults: EmailDefaults;
    recurring: RecurringSchedule | null;
    frequencies: Record<string, string>;
    taxCodes: TaxCodes;
    history?: HistoryEntry[];
}>();

const inv = computed(() => props.invoice);
const status = computed(() => inv.value.display_status);
const isOpen = computed(() => inv.value.status === 'sent');
const totals = computed<Totals>(() => {
    const subtotal = Number(inv.value.subtotal) || inv.value.items.reduce((s, i) => s + Number(i.amount), 0);
    const taxes: TaxLine[] = inv.value.tax_breakdown?.length
        ? inv.value.tax_breakdown
        : inv.value.tax_percent > 0
          ? [{ label: `${inv.value.tax_name || 'Tax'} ${inv.value.tax_percent}%`, amount: Number(inv.value.tax_total) }]
          : [];
    return {
        subtotal,
        discount: Number(inv.value.discount_amount) || 0,
        taxes,
        taxTotal: Number(inv.value.tax_total) || 0,
        shipping: Number(inv.value.shipping) || 0,
        lateFee: Number(inv.value.late_fee) || 0,
        total: Number(inv.value.total),
    };
});
const paper = computed(() => ({ ...inv.value, terms_label: inv.value.payment_terms }));
const paidPct = computed(() => (inv.value.total > 0 ? Math.min(100, Math.round((inv.value.amount_paid / inv.value.total) * 100)) : 0));

const dueText = computed(() => {
    const d = daysFromToday(inv.value.due_date);
    if (status.value === 'paid') return inv.value.paid_at ? `Paid ${formatDate(inv.value.paid_at.slice(0, 10))}` : 'Paid';
    if (d === null) return 'No due date';
    if (d < 0) return `${-d} ${-d === 1 ? 'day' : 'days'} overdue`;
    if (d === 0) return 'Due today';
    return `Due in ${d} ${d === 1 ? 'day' : 'days'}`;
});

const steps = computed(() => [
    { label: 'Sent', icon: Send, done: true, at: inv.value.sent_at },
    { label: 'Viewed', icon: Eye, done: !!inv.value.viewed_at, at: inv.value.viewed_at },
    { label: 'Paid', icon: Wallet, done: inv.value.status === 'paid', at: inv.value.paid_at },
]);

const busy = ref(false);
function setStatus(value: InvoiceStatus) {
    busy.value = true;
    router.put(invoicesRoutes.updateStatus(inv.value.id).url, { status: value }, { preserveScroll: true, onFinish: () => (busy.value = false) });
}

const sending = ref(
    inv.value.status === 'draft' && can.value.edit && (usePage().flash.composeInvoice === inv.value.id || /[?&]send=1/.test(usePage().url)),
);
const reminding = ref(false);
const paying = ref(false);
const scheduling = ref(false);
const addingFee = ref(false);
const canChargeFee = usePlanFeature('late_fees');
const addFee = () => (canChargeFee.value ? (addingFee.value = true) : openUpgrade('late_fees'));
const removeFee = () => router.delete(lateFeeRoutes.destroy(inv.value.id).url, { preserveScroll: true });
const confirmDelete = ref(false);
function destroy() {
    busy.value = true;
    router.delete(invoicesRoutes.destroy(inv.value.id).url, { onFinish: () => (busy.value = false) });
}
const removingPayment = ref<Payment | null>(null);
const removingOpen = computed({ get: () => !!removingPayment.value, set: (v) => !v && (removingPayment.value = null) });
function removePayment() {
    router.delete(paymentsRoutes.destroy([inv.value.id, removingPayment.value!.id]).url, {
        preserveScroll: true,
        onFinish: () => (removingPayment.value = null),
    });
}

// A new draft with the same client and lines, dated today
const duplicate = () => router.post(invoicesRoutes.duplicate(inv.value.id).url);
</script>

<template>
    <AuthenticatedLayout :title="inv.invoice_number" :crumbs="[{ label: 'Invoices', href: invoicesRoutes.index().url }]" wide document-actions>
        <template #subtitle>{{ inv.client?.name ?? inv.to_name ?? 'No client' }} · {{ formatMoney(inv.total, inv.currency) }}</template>
        <template #actions>
            <a :href="invoicesRoutes.download(inv.id).url" target="_blank" class="btn-secondary max-sm:px-4"
                ><Download class="ic max-sm:hidden" />Download PDF</a
            >
            <Link v-if="can.edit" :href="invoicesRoutes.edit(inv.id).url" class="btn-secondary max-sm:px-4"
                ><Pencil class="ic max-sm:hidden" />Edit</Link
            >
            <button v-if="can.edit && inv.status === 'draft'" type="button" class="btn-primary max-sm:px-4" @click="sending = true">
                <Send class="ic max-sm:hidden" />Send
            </button>
            <button v-else-if="can.edit && status === 'overdue'" type="button" class="btn-primary max-sm:px-4" @click="reminding = true">
                <BellRing class="ic max-sm:hidden" />Send reminder
            </button>
            <button v-else-if="can.edit && isOpen" type="button" class="btn-primary max-sm:px-4" @click="paying = true">
                <Wallet class="ic max-sm:hidden" />Record payment
            </button>
            <DropdownMenuRoot v-if="can.edit">
                <DropdownMenuTrigger class="btn-secondary w-10 px-0" aria-label="More actions"><Ellipsis class="ic" /></DropdownMenuTrigger>
                <DropdownMenuPortal>
                    <DropdownMenuContent align="end" :side-offset="8" class="menu pop w-60">
                        <DropdownMenuItem v-if="inv.status === 'draft'" class="menu-i" @select="setStatus('sent')"
                            ><CircleCheck class="ic text-muted-foreground" />Mark sent without emailing</DropdownMenuItem
                        >
                        <DropdownMenuItem v-if="inv.status !== 'draft'" class="menu-i" @select="sending = true"
                            ><Mail class="ic text-muted-foreground" />Email invoice</DropdownMenuItem
                        >
                        <DropdownMenuItem v-if="isOpen && status !== 'overdue'" class="menu-i" @select="reminding = true"
                            ><BellRing class="ic text-muted-foreground" />Send a reminder</DropdownMenuItem
                        >
                        <DropdownMenuItem v-if="status === 'overdue'" class="menu-i" @select="paying = true"
                            ><Wallet class="ic text-muted-foreground" />Record payment</DropdownMenuItem
                        >
                        <DropdownMenuItem v-if="isOpen" class="menu-i" @select="setStatus('paid')"
                            ><CircleCheck class="ic text-muted-foreground" />Mark paid in full</DropdownMenuItem
                        >
                        <DropdownMenuItem v-if="status === 'overdue' && !inv.late_fee" class="menu-i" @select="addFee"
                            ><CircleDollarSign class="ic text-muted-foreground" />Add a late fee</DropdownMenuItem
                        >
                        <DropdownMenuItem v-if="isOpen && inv.late_fee" class="menu-i" @select="removeFee"
                            ><Undo2 class="ic text-muted-foreground" />Remove the late fee</DropdownMenuItem
                        >
                        <DropdownMenuItem class="menu-i" @select="duplicate"><Copy class="ic text-muted-foreground" />Duplicate</DropdownMenuItem>
                        <DropdownMenuItem v-if="inv.client_id || recurring" class="menu-i" @select="scheduling = true"
                            ><Repeat class="ic text-muted-foreground" />{{ recurring ? 'Recurring schedule' : 'Make recurring' }}</DropdownMenuItem
                        >
                        <DropdownMenuItem v-if="inv.status === 'sent' && !payments.length" class="menu-i" @select="setStatus('draft')"
                            ><Undo2 class="ic text-muted-foreground" />Back to draft</DropdownMenuItem
                        >
                        <DropdownMenuSeparator class="my-1 h-px bg-border" />
                        <DropdownMenuItem class="menu-i text-destructive" @select="confirmDelete = true"
                            ><Trash2 class="ic" />Delete</DropdownMenuItem
                        >
                    </DropdownMenuContent>
                </DropdownMenuPortal>
            </DropdownMenuRoot>
        </template>

        <div class="grid grid-cols-1 gap-stack lg:grid-cols-main-aside">
            <div class="rise" style="--i: 1">
                <InvoicePaper
                    :invoice="paper"
                    :client="inv.client"
                    :totals="totals"
                    :currency="inv.currency"
                    :business="business"
                    :tax-codes="taxCodes"
                    :payments="payments"
                    :status="status"
                />
            </div>
            <!-- On phones the amount comes before the paper, the rest after it -->
            <aside class="grid content-start gap-stack max-lg:contents">
                <!-- Money -->
                <section class="panel rise max-lg:order-first" style="--i: 2">
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-muted-foreground">{{
                            isOpen && inv.amount_paid > 0 ? 'Still owed' : status === 'paid' ? 'Total' : 'Amount due'
                        }}</span><StatusBadge :status="status" />
                    </div>
                    <div class="money num mt-3 text-3xl tracking-tight">
                        {{ formatMoney(status === 'paid' ? inv.total : inv.balance, inv.currency) }}
                    </div>
                    <p class="mt-1 text-sm" :class="status === 'overdue' ? 'text-overdue-fg' : 'text-muted-foreground'">{{ dueText }}</p>
                    <StatusSteps v-if="inv.status !== 'draft'" :steps="steps" />
                    <p v-if="inv.deposit_due" class="mt-1 text-sm font-medium">
                        {{ formatMoney(inv.deposit_due, inv.currency) }} deposit {{ inv.status === 'draft' ? 'comes first' : 'due now' }}
                    </p>
                    <p v-if="inv.late_fee" class="mt-1 text-sm text-muted-foreground">
                        Includes a {{ formatMoney(inv.late_fee, inv.currency) }} late fee
                    </p>
                    <div v-if="inv.amount_paid > 0 && status !== 'paid'" class="mt-4">
                        <div
                            class="h-2 overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            :aria-valuenow="paidPct"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            :aria-label="`${paidPct}% paid`"
                        >
                            <div class="h-full rounded-full bg-paid-fg" :style="{ width: paidPct + '%' }"></div>
                        </div>
                        <p class="mt-2 text-xs text-muted-foreground">
                            {{ formatMoney(inv.amount_paid, inv.currency) }} of {{ formatMoney(inv.total, inv.currency) }} paid
                        </p>
                    </div>
                    <div v-if="portalUrl" class="mt-4 grid gap-3">
                        <CopyLink :url="portalUrl" :label="payUrl ? 'Link for your client to view the invoice' : 'Link for your client to view it'" />
                        <!-- Straight to card payment for what's owed; also on the PDF and in the email -->
                        <CopyLink v-if="payUrl" :url="payUrl" label="Pay link (card payment by Stripe)" />
                    </div>
                </section>

                <!-- Payments -->
                <section v-if="inv.status !== 'draft'" class="panel rise max-lg:order-first" style="--i: 3" aria-labelledby="h-pay">
                    <div class="mb-3 flex items-center justify-between">
                        <h2 id="h-pay" class="ct"><Wallet aria-hidden="true" />Payments</h2>
                        <button v-if="can.edit && isOpen" type="button" class="btn-ghost btn-sm text-primary" @click="paying = true">
                            <Plus class="ic" />Add
                        </button>
                    </div>
                    <ul v-if="payments.length" class="text-sm">
                        <li v-for="p in payments" :key="p.id" class="flex items-center gap-3 py-3">
                            <div class="min-w-0 flex-1">
                                <div class="num font-medium">{{ formatMoney(p.amount, inv.currency) }}</div>
                                <div class="truncate text-xs text-muted-foreground">
                                    {{ formatDate(p.paid_at) }} · {{ paymentMethods[p.method] ?? p.method
                                    }}<template v-if="p.reference"> · {{ p.reference }}</template>
                                </div>
                            </div>
                            <button
                                v-if="can.edit && p.method !== 'stripe'"
                                type="button"
                                class="btn-icon h-8 w-8 text-muted-foreground hover:text-destructive"
                                :aria-label="`Remove payment of ${formatMoney(p.amount, inv.currency)}`"
                                @click="removingPayment = p"
                            >
                                <X class="ic" />
                            </button>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">No payments yet. Record part or all of it when the money comes in.</p>
                </section>

                <AttachmentsPanel :invoice-id="inv.id" :files="attachments" style="--i: 4" />

                <!-- Details -->
                <section class="panel rise text-sm" style="--i: 4">
                    <dl class="grid gap-3">
                        <div class="flex justify-between gap-3">
                            <dt class="text-muted-foreground">Client</dt>
                            <dd class="truncate">
                                <Link
                                    v-if="inv.client"
                                    :href="clientsRoutes.show(inv.client.id).url"
                                    class="tap-area font-medium text-primary hover:underline"
                                    >{{ inv.client.name }}</Link><span v-else>{{ inv.to_name || '—' }}</span>
                            </dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-muted-foreground">Issued</dt>
                            <dd>{{ formatDate(inv.date) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-muted-foreground">Due</dt>
                            <dd>{{ formatDate(inv.due_date) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-muted-foreground">Terms</dt>
                            <dd>{{ inv.payment_terms || '—' }}</dd>
                        </div>
                        <div v-if="inv.po_number" class="flex justify-between gap-3">
                            <dt class="text-muted-foreground">PO</dt>
                            <dd>{{ inv.po_number }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-muted-foreground">Currency</dt>
                            <dd>{{ inv.currency }}</dd>
                        </div>
                        <div v-if="inv.viewed_at" class="flex justify-between gap-3">
                            <dt class="text-muted-foreground">Client viewed</dt>
                            <dd>{{ formatDate(inv.viewed_at.slice(0, 10)) }}</dd>
                        </div>
                        <div v-if="inv.estimate" class="flex justify-between gap-3">
                            <dt class="text-muted-foreground">From estimate</dt>
                            <dd>
                                <Link
                                    :href="estimatesRoutes.show(inv.estimate.id).url"
                                    class="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                                    ><FileText class="ic-sm" />{{ inv.estimate.invoice_number }}</Link
                                >
                            </dd>
                        </div>
                        <div v-if="recurring" class="flex justify-between gap-3">
                            <dt class="text-muted-foreground">Repeats</dt>
                            <dd class="text-right">
                                <Link :href="recurringRoutes.index().url" class="font-medium text-primary hover:underline">{{
                                    frequencies[recurring.frequency]
                                }}</Link><span class="block text-xs text-muted-foreground">{{
                                    recurring.is_active ? `Next ${formatDate(recurring.next_run_on)}` : 'Paused'
                                }}</span>
                            </dd>
                        </div>
                    </dl>
                </section>

                <!-- History -->
                <section class="panel rise" style="--i: 5" aria-labelledby="h-history">
                    <h2 id="h-history" class="ct mb-4"><History aria-hidden="true" />Timeline</h2>
                    <Deferred data="history">
                        <template #fallback>
                            <div class="grid gap-4">
                                <div v-for="n in 3" :key="n" class="flex gap-3">
                                    <span class="skel h-8 w-8 rounded-full"></span
                                    ><span class="grid flex-1 gap-2 pt-1"
                                        ><span class="skel h-3 w-4/5"></span><span class="skel h-3 w-1/3"></span
                                    ></span>
                                </div>
                            </div>
                        </template>
                        <ActivityTimeline v-if="history?.length" :entries="history" />
                        <p v-else class="text-sm text-muted-foreground">When it’s sent, viewed and paid, it shows here.</p>
                    </Deferred>
                </section>
            </aside>
        </div>

        <SendDocumentModal v-model:open="sending" :url="invoicesRoutes.send(inv.id).url" :defaults="emailDefaults" :files="attachments.length" />
        <SendDocumentModal v-model:open="reminding" :url="invoicesRoutes.send(inv.id).url" :defaults="emailDefaults" reminder />
        <RecordPaymentModal v-model:open="paying" :invoice="inv" :methods="paymentMethods" />
        <LateFeeModal v-model:open="addingFee" :invoice="inv" :suggested="lateFeeSuggested" />
        <RecurringModal v-model:open="scheduling" :invoice="inv" :profile="recurring" :frequencies="frequencies" />
        <ConfirmDialog
            v-model:open="removingOpen"
            title="Remove this payment?"
            :description="
                removingPayment
                    ? `${formatMoney(removingPayment.amount, inv.currency)} from ${formatDate(removingPayment.paid_at)} comes off ${inv.invoice_number}, and what’s owed goes back up.`
                    : ''
            "
            confirm-label="Remove payment"
            @confirm="removePayment"
        />
        <ConfirmDialog
            v-model:open="confirmDelete"
            :title="`Delete ${inv.invoice_number}?`"
            description="It goes to the trash for 30 days, where you can restore it."
            confirm-label="Move to trash"
            :busy="busy"
            @confirm="destroy"
        />
    </AuthenticatedLayout>
</template>
