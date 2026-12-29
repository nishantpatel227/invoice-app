<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { CircleCheck, CircleX, CreditCard, Download, LayoutList, Paperclip, PartyPopper, Copy, Check } from 'lucide-vue-next';
import PortalLayout from '@/Layouts/PortalLayout.vue';
import InvoicePaper from '@/Components/invoice/InvoicePaper.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import Modal from '@/Components/ui/Modal.vue';
import type { Business, Client, DisplayStatus, InvoiceFile, TaxCodes, TaxLine } from '@/types';
import type { PaperInvoice } from '@/types/documents';
import { formatMoney } from '@/lib/money';
import { fileSize } from '@/lib/utils';
import { daysFromToday, formatDate } from '@/lib/dates';

interface PortalDocument extends PaperInvoice {
    payment_terms?: string | null;
    subtotal: number;
    discount: number;
    discount_type: string | null;
    discount_amount: number;
    shipping: number;
    tax_total: number;
    tax_breakdown: TaxLine[] | null;
    total: number;
    balance: number;
    amount_paid: number;
    deposit_due: number;
    late_fee: number;
    currency: string;
    display_status: DisplayStatus;
}

const props = defineProps<{
    business: Business;
    type: string;
    document: PortalDocument;
    client?: Client | null;
    payments: { amount: number; paid_at: string; method: string }[];
    attachments: InvoiceFile[];
    canPay?: boolean;
    canRespond?: boolean;
    justPaid?: boolean;
    portalUrl?: string | null;
    taxCodes?: TaxCodes;
    urls: { pdf: string; pay: string; respond: string };
}>();

const doc = computed(() => props.document);
const isEstimate = computed(() => props.type === 'estimate');
const deposit = computed(() => (isEstimate.value ? 0 : doc.value.deposit_due));
const label = computed(() => (isEstimate.value ? 'Estimate' : 'Invoice'));
const status = computed(() => doc.value.display_status);
const totals = computed(() => {
    const subtotal = Number(doc.value.subtotal);
    return {
        subtotal,
        discount: Number(doc.value.discount_amount) || 0,
        taxes: doc.value.tax_breakdown ?? [],
        taxTotal: Number(doc.value.tax_total) || 0,
        shipping: Number(doc.value.shipping) || 0,
        lateFee: Number(doc.value.late_fee) || 0,
        total: Number(doc.value.total),
    };
});
const when = computed(() => {
    if (isEstimate.value) {
        const d = daysFromToday(doc.value.valid_until);
        return d === null
            ? ''
            : d < 0
              ? `This estimate expired ${formatDate(doc.value.valid_until)}`
              : `Valid until ${formatDate(doc.value.valid_until)}`;
    }
    if (status.value === 'paid') return 'Paid in full. Thank you!';
    const d = daysFromToday(doc.value.due_date);
    if (deposit.value) {
        const rest = formatMoney(doc.value.balance - deposit.value, doc.value.currency);
        return `Balance ${rest} due ${d === null ? 'later' : formatDate(doc.value.due_date)}`;
    }
    if (d === null) return '';
    return d < 0 ? `Was due ${formatDate(doc.value.due_date)}` : d === 0 ? 'Due today' : `Due ${formatDate(doc.value.due_date)}`;
});

const paying = ref(false);
const pay = () => router.post(props.urls.pay, {}, { onStart: () => (paying.value = true), onFinish: () => (paying.value = false) });

// The business's own payment details, next to the amount while something is owed
const howToPay = computed(() => (!isEstimate.value && status.value !== 'paid' && doc.value.balance > 0 ? doc.value.terms?.trim() : ''));
// An address or an account number; "E-transfer" alone is nothing to copy, so the client is told who to ask
const canCopy = computed(() => /[@\d]/.test(howToPay.value ?? ''));
const copied = ref(false);
async function copyPayment() {
    await navigator.clipboard?.writeText(howToPay.value ?? '');
    copied.value = true;
    setTimeout(() => (copied.value = false), 1800);
}

const answer = ref<'accepted' | 'declined' | null>(null);
const answerOpen = computed({ get: () => !!answer.value, set: (v) => !v && (answer.value = null) });
const respond = useForm({ decision: '', comment: '' });
function sendAnswer() {
    respond.decision = answer.value ?? '';
    respond.post(props.urls.respond, { preserveScroll: true, onSuccess: () => (answer.value = null) });
}
</script>

<template>
    <PortalLayout :title="`${label} ${doc.invoice_number} from ${business.name}`" :business="business" :contact="false">
        <div v-if="justPaid && status !== 'paid'" class="rise mb-6 flex items-start gap-3 rounded-lg bg-pill p-6 text-pill-foreground" role="status">
            <PartyPopper class="ic-md mt-1" /><span>Thank you, your payment went through. It can take a minute to show here.</span>
        </div>

        <div class="grid grid-cols-1 gap-stack lg:grid-cols-main-aside">
            <div class="rise order-2 lg:order-1" style="--i: 2">
                <InvoicePaper
                    page-title
                    :invoice="doc"
                    :client="client"
                    :totals="totals"
                    :currency="doc.currency"
                    :business="business"
                    :kind="type"
                    :tax-codes="taxCodes"
                    :payments="payments"
                    :status="status"
                    hide-status
                />
            </div>

            <aside class="order-1 grid grid-cols-[minmax(0,1fr)] content-start gap-4 lg:order-2">
                <section class="band rise canopy" style="--i: 1">
                    <div class="flex items-center justify-between gap-3">
                        <span>{{ label }} {{ doc.invoice_number }}</span
                        ><StatusBadge :status="status" />
                    </div>
                    <div class="mt-8 text-muted-foreground">
                        {{ isEstimate ? 'Total' : status === 'paid' ? 'Paid in full' : deposit ? 'Deposit due now' : 'Amount due' }}
                    </div>
                    <div class="owed num mt-1 font-bold tracking-tight">
                        {{ formatMoney(isEstimate || status === 'paid' ? doc.total : deposit || doc.balance, doc.currency) }}
                    </div>
                    <p class="mt-1" :class="status === 'overdue' ? 'font-semibold' : 'text-muted-foreground'">{{ when }}</p>

                    <div v-if="howToPay" class="howpay" data-test="how-to-pay">
                        <b>How to pay</b>
                        <p class="whitespace-pre-line">{{ howToPay }}</p>
                        <button v-if="canCopy" type="button" class="btn-duo glass mt-4 w-full" @click="copyPayment">
                            <component :is="copied ? Check : Copy" class="ic" />{{ copied ? 'Copied' : 'Copy payment details' }}
                        </button>
                        <p v-else-if="business.email" class="text-sm!">
                            Need the details?
                            <a
                                :href="`mailto:${business.email}?subject=${encodeURIComponent(`Invoice ${doc.invoice_number}`)}`"
                                class="font-medium underline"
                                >Email {{ business.name }}</a
                            >
                        </p>
                    </div>

                    <div class="mt-8 grid gap-3">
                        <button v-if="canPay" type="button" class="btn-duo w-full" :disabled="paying" @click="pay">
                            <CreditCard class="ic" />Pay {{ formatMoney(deposit || doc.balance, doc.currency) }} {{ deposit ? 'deposit' : 'now' }}
                        </button>
                        <template v-if="canRespond">
                            <button type="button" class="btn-duo yes w-full" @click="answer = 'accepted'">
                                <CircleCheck class="ic" />Accept estimate
                            </button>
                            <button type="button" class="btn-duo no w-full" @click="answer = 'declined'"><CircleX class="ic" />Decline</button>
                        </template>
                        <a :href="urls.pdf" target="_blank" class="btn-duo w-full" :class="(canPay || canRespond) && 'glass'"
                            ><Download class="ic" />Download PDF</a
                        >
                    </div>
                    <p v-if="canPay" class="mt-4 text-center text-sm text-muted-foreground">Secure card payment by Stripe</p>
                    <p v-if="isEstimate && ['accepted', 'converted'].includes(status)" class="mt-6 text-base">
                        You accepted this estimate. {{ business.name }} will be in touch.
                    </p>
                </section>

                <section v-if="attachments.length" class="sheet rise" style="--i: 2">
                    <h3 class="mb-2 font-semibold">Files</h3>
                    <ul>
                        <li v-for="f in attachments" :key="f.url" class="flex items-center gap-3 py-2">
                            <Paperclip class="ic text-muted-foreground" />
                            <a :href="f.url" class="min-w-0 flex-1 truncate font-medium text-primary hover:underline">{{ f.name }}</a>
                            <span class="shrink-0 text-sm text-muted-foreground">{{ fileSize(f.size) }}</span>
                        </li>
                    </ul>
                </section>

                <Link v-if="portalUrl" :href="portalUrl" class="btn-duo quiet rise" style="--i: 3"
                    ><LayoutList class="ic" />See all your invoices</Link
                >
            </aside>
        </div>

        <Modal
            v-model:open="answerOpen"
            :title="answer === 'accepted' ? 'Accept this estimate?' : 'Decline this estimate?'"
            :description="
                answer === 'accepted' ? `${business.name} will be told right away and will follow up.` : `Let ${business.name} know why, if you like.`
            "
        >
            <form class="grid gap-4" @submit.prevent="sendAnswer">
                <label class="grid gap-2 text-sm"
                    ><span class="font-medium">Message <span class="font-normal text-muted-foreground">(optional)</span></span
                    ><textarea v-model="respond.comment" rows="3" class="field" maxlength="1000"></textarea>
                </label>
                <div class="flex justify-end gap-3">
                    <button type="button" class="btn-secondary" @click="answer = null">Cancel</button>
                    <button type="submit" :class="answer === 'accepted' ? 'btn-primary' : 'btn-danger'" :disabled="respond.processing">
                        {{ answer === 'accepted' ? 'Accept' : 'Decline' }}
                    </button>
                </div>
            </form>
        </Modal>
    </PortalLayout>
</template>
