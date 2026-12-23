<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { CircleCheck, CircleX, CreditCard, Download, LayoutList, PartyPopper } from 'lucide-vue-next';
import PortalLayout from '@/Layouts/PortalLayout.vue';
import InvoicePaper from '@/Components/invoice/InvoicePaper.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import Modal from '@/Components/ui/Modal.vue';
import type { Business, Client, DisplayStatus, TaxCodes, TaxLine } from '@/types';
import type { PaperInvoice } from '@/types/documents';
import { formatMoney } from '@/lib/money';
import { daysFromToday, formatDate } from '@/lib/dates';

interface PortalDocument extends PaperInvoice {
    payment_terms?: string | null;
    subtotal: number;
    discount: number;
    shipping: number;
    tax_total: number;
    tax_breakdown: TaxLine[] | null;
    total: number;
    balance: number;
    amount_paid: number;
    currency: string;
    display_status: DisplayStatus;
}

const props = defineProps<{
    business: Business;
    type: string;
    document: PortalDocument;
    client?: Client | null;
    payments: { amount: number; paid_at: string; method: string }[];
    canPay?: boolean;
    canRespond?: boolean;
    justPaid?: boolean;
    portalUrl?: string | null;
    taxCodes?: TaxCodes;
    urls: { pdf: string; pay: string; respond: string };
}>();

const doc = computed(() => props.document);
const isEstimate = computed(() => props.type === 'estimate');
const label = computed(() => (isEstimate.value ? 'Estimate' : 'Invoice'));
const status = computed(() => doc.value.display_status);
const totals = computed(() => {
    const subtotal = Number(doc.value.subtotal);
    return {
        subtotal,
        discount: Math.round(subtotal * (doc.value.discount || 0)) / 100,
        taxes: doc.value.tax_breakdown ?? [],
        taxTotal: Number(doc.value.tax_total) || 0,
        shipping: Number(doc.value.shipping) || 0,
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
    if (d === null) return '';
    return d < 0 ? `Was due ${formatDate(doc.value.due_date)}` : d === 0 ? 'Due today' : `Due ${formatDate(doc.value.due_date)}`;
});

const paying = ref(false);
const pay = () => router.post(props.urls.pay, {}, { onStart: () => (paying.value = true), onFinish: () => (paying.value = false) });

const answer = ref<'accepted' | 'declined' | null>(null);
const answerOpen = computed({ get: () => !!answer.value, set: (v) => !v && (answer.value = null) });
const respond = useForm({ decision: '', comment: '' });
function sendAnswer() {
    respond.decision = answer.value ?? '';
    respond.post(props.urls.respond, { preserveScroll: true, onSuccess: () => (answer.value = null) });
}
</script>

<template>
    <PortalLayout :title="`${label} ${doc.invoice_number} from ${business.name}`" :business="business">
        <div
            v-if="justPaid && status !== 'paid'"
            class="rise mb-5 flex items-start gap-3 rounded-xl border border-border bg-(--paid-bg) p-4 text-sm text-(--paid-fg)"
            role="status"
        >
            <PartyPopper class="mt-0.5 h-5 w-5 shrink-0" /><span>Thank you, your payment went through. It can take a minute to show here.</span>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
            <div class="rise order-2 lg:order-1" style="--i: 2">
                <InvoicePaper
                    :invoice="doc"
                    :client="client"
                    :totals="totals"
                    :currency="doc.currency"
                    :business="business"
                    :kind="type"
                    :tax-codes="taxCodes"
                    :payments="payments"
                    :status="status"
                />
            </div>

            <aside class="order-1 grid grid-cols-[minmax(0,1fr)] content-start gap-4 lg:order-2">
                <section class="panel rise" style="--i: 1">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-sm text-muted-foreground">{{ label }} {{ doc.invoice_number }}</span
                        ><StatusBadge :status="status" />
                    </div>
                    <div class="mt-3 text-sm text-muted-foreground">{{ isEstimate ? 'Total' : status === 'paid' ? 'Total' : 'Amount due' }}</div>
                    <div class="num text-3xl font-semibold tracking-tight">
                        {{ formatMoney(isEstimate || status === 'paid' ? doc.total : doc.balance, doc.currency) }}
                    </div>
                    <p class="mt-1 text-sm" :class="status === 'overdue' ? 'text-(--overdue-fg)' : 'text-muted-foreground'">{{ when }}</p>

                    <div class="mt-5 grid gap-2">
                        <button
                            v-if="canPay"
                            type="button"
                            class="btn-primary w-full justify-center py-2.5 text-base"
                            :disabled="paying"
                            @click="pay"
                        >
                            <CreditCard class="ic" />Pay {{ formatMoney(doc.balance, doc.currency) }} now
                        </button>
                        <template v-if="canRespond">
                            <button type="button" class="btn-primary w-full justify-center py-2.5" @click="answer = 'accepted'">
                                <CircleCheck class="ic" />Accept estimate
                            </button>
                            <button type="button" class="btn-secondary w-full justify-center" @click="answer = 'declined'">
                                <CircleX class="ic" />Decline
                            </button>
                        </template>
                        <a :href="urls.pdf" target="_blank" class="btn-secondary w-full justify-center"><Download class="ic" />Download PDF</a>
                    </div>
                    <p v-if="canPay" class="mt-3 text-center text-xs text-muted-foreground">Secure card payment by Stripe</p>
                    <p
                        v-else-if="!isEstimate && status !== 'paid' && doc.terms"
                        class="mt-4 rounded-lg bg-muted/60 p-3 text-xs wrap-anywhere whitespace-pre-line text-muted-foreground"
                    >
                        {{ doc.terms }}
                    </p>
                    <p
                        v-if="isEstimate && ['accepted', 'converted'].includes(status)"
                        class="mt-4 rounded-lg bg-(--paid-bg) p-3 text-sm text-(--paid-fg)"
                    >
                        You accepted this estimate. {{ business.name }} will be in touch.
                    </p>
                </section>

                <section v-if="payments.length" class="panel rise text-sm" style="--i: 2">
                    <h3 class="mb-2 font-semibold">Payments received</h3>
                    <ul class="divide-y divide-border">
                        <li v-for="(p, i) in payments" :key="i" class="flex justify-between py-2">
                            <span class="text-muted-foreground">{{ formatDate(p.paid_at) }}</span><span class="num font-medium">{{
                                formatMoney(p.amount, doc.currency)
                            }}</span>
                        </li>
                    </ul>
                </section>

                <Link v-if="portalUrl" :href="portalUrl" class="btn-ghost rise justify-center text-sm" style="--i: 3"
                    ><LayoutList class="ic" />All your invoices from {{ business.name }}</Link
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
                <label class="grid gap-1.5 text-sm"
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
