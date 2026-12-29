<script setup lang="ts">
// Settings › Billing (owners): the team's plan, subscribing with Stripe Checkout, monthly/yearly, cancelling,
// the card (Stripe's billing portal) and the plan's receipts (shown in InvoLeaf, BillingReceipt.vue). The webhook keeps the plan in step (BillingWebhookController).
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import { formatDate } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { daysLeft, planPrice, receiptStatus, startTrial, startingTrial, yearlySaving, type PlanReceipt } from '@/lib/plan';
import { plural } from '@/lib/utils';
import { pricing } from '@/routes';
import billingRoutes from '@/routes/billing';
import { Deferred, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, CircleAlert, CreditCard, Download, Receipt, Sparkles } from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref } from 'vue';

interface Subscription {
    status: string;
    interval: 'month' | 'year' | null;
    renewsAt: string | null;
    cancels: boolean;
    paymentFailedAt: string | null;
}

const props = defineProps<{
    subscription: Subscription | null;
    prices: { monthly: number; yearly: number };
    currency: string;
    enabled: boolean;
    hasCustomer: boolean;
    justSubscribed: boolean;
    receipts?: PlanReceipt[] | null;
}>();

const page = usePage();
const plan = computed(() => page.props.auth.plan);
const team = computed(() => page.props.auth.team);

const active = computed(() => !!props.subscription && ['trialing', 'active', 'past_due'].includes(props.subscription.status));
const pastDue = computed(() => props.subscription?.status === 'past_due');
const saving = computed(() => yearlySaving(props.prices.monthly, props.prices.yearly));
const intervalPrice = computed(() => planPrice(props.subscription?.interval === 'year' ? props.prices.yearly : props.prices.monthly, props.currency));
const trialDays = computed(() => daysLeft(plan.value?.trialEndsAt));

// ---- Subscribe ----
const period = ref<'monthly' | 'yearly'>('monthly');
const busy = ref(false);
function subscribe() {
    busy.value = true;
    router.post(billingRoutes.checkout().url, { interval: period.value }, { onFinish: () => (busy.value = false) });
}
function openPortal() {
    busy.value = true;
    router.post(billingRoutes.portal().url, {}, { onFinish: () => (busy.value = false) });
}
function switchTo(interval: 'monthly' | 'yearly') {
    busy.value = true;
    router.put(billingRoutes.interval().url, { interval }, { preserveScroll: true, onFinish: () => (busy.value = false) });
}
const cancelling = ref(false);
function cancel() {
    router.post(billingRoutes.cancel().url, {}, { preserveScroll: true });
}
function resume() {
    router.post(billingRoutes.resume().url, {}, { preserveScroll: true });
}

// Back from Checkout: the webhook may be a few seconds behind, so check again a few times
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    if (!props.justSubscribed || active.value) return;
    let tries = 0;
    timer = setInterval(() => {
        if (active.value || ++tries > 10) return clearInterval(timer);
        router.reload({ only: ['subscription', 'auth'] });
    }, 3000);
});
onUnmounted(() => clearInterval(timer));
</script>

<template>
    <AuthenticatedLayout title="Billing" :subtitle="`Plan and payments for ${team?.name ?? 'your team'}`">
        <div class="wide grid max-w-4xl gap-stack">
            <div
                v-if="justSubscribed"
                class="rise flex items-center gap-3 rounded-md bg-primary-soft px-4 py-3 text-sm text-primary-soft-foreground"
                style="--i: 1"
                role="status"
            >
                <Sparkles class="ic" />
                <span v-if="active">Thank you! You’re on Pro.</span>
                <span v-else>Thank you! Checkout is finished. Your plan updates in a moment.</span>
            </div>

            <div v-if="pastDue" class="flex items-center gap-3 rounded-lg bg-overdue-bg px-4 py-3 text-sm" role="alert">
                <CircleAlert class="ic text-destructive" />
                <span class="flex-1">Your last payment didn’t go through. Update your card so Pro carries on. Stripe tries again for you.</span>
                <button type="button" class="btn-primary btn-sm" :disabled="busy" @click="openPortal">Update card</button>
            </div>

            <!-- The plan -->
            <section class="panel rise" style="--i: 2" aria-labelledby="h-plan">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 id="h-plan" class="ct"><Sparkles aria-hidden="true" />Your plan</h2>
                        <p class="app-title mt-2 text-2xl!" data-test="plan-name">
                            <template v-if="active">Pro · {{ subscription?.interval === 'year' ? 'yearly' : 'monthly' }}</template>
                            <template v-else-if="plan?.subscribed">Pro</template>
                            <template v-else-if="plan?.onTrial">Free trial of Pro</template>
                            <template v-else>Free</template>
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            <template v-if="active && subscription?.cancels">
                                Cancelled. You keep Pro until {{ formatDate(subscription.renewsAt) }}, then move to the free plan.
                            </template>
                            <template v-else-if="active && subscription?.status === 'trialing'">
                                Your first payment of {{ intervalPrice }} is on {{ formatDate(subscription.renewsAt) }}, when your trial ends.
                            </template>
                            <template v-else-if="active">Renews on {{ formatDate(subscription?.renewsAt) }} for {{ intervalPrice }}.</template>
                            <template v-else-if="plan?.subscribed"
                                >Set up by InvoLeaf, with nothing to pay{{ plan.freeUntil ? ` until ${formatDate(plan.freeUntil)}` : '' }}.</template
                            >
                            <template v-else-if="plan?.onTrial">
                                {{ trialDays > 0 ? `${plural(trialDays, 'day')} left (ends ${formatDate(plan.trialEndsAt)})` : 'Ends today' }}.
                                Subscribe now and you won’t be charged until the trial ends.
                            </template>
                            <template v-else-if="plan?.canStartTrial">
                                Unlimited invoices and PDFs, 10 invoice emails a day, 3 saved clients and 1 product. Try more of each, estimates,
                                unlimited emailing, reminders and more free for {{ plan.trialDays }} days, no card needed.
                            </template>
                            <template v-else
                                >Unlimited invoices and PDFs, 10 invoice emails a day, 3 saved clients and 1 product. Upgrade for more of each,
                                estimates, unlimited emailing, reminders and more.</template
                            >
                        </p>
                    </div>
                    <Link :href="pricing().url" class="text-sm font-medium text-primary hover:underline">Compare plans</Link>
                </div>

                <!-- Subscribed: switch, cancel, card -->
                <div v-if="active" class="mt-6 flex flex-wrap gap-2">
                    <button type="button" class="btn-secondary" :disabled="busy" @click="openPortal">
                        <CreditCard class="ic" />Card and billing details
                    </button>
                    <template v-if="!subscription?.cancels">
                        <button
                            v-if="subscription?.interval === 'month'"
                            type="button"
                            class="btn-secondary"
                            :disabled="busy"
                            @click="switchTo('yearly')"
                        >
                            Switch to yearly (save {{ saving }}%)
                        </button>
                        <button v-else type="button" class="btn-secondary" :disabled="busy" @click="switchTo('monthly')">Switch to monthly</button>
                        <button type="button" class="btn-ghost text-destructive sm:ml-auto" @click="cancelling = true">Cancel Pro</button>
                    </template>
                    <button v-else type="button" class="btn-primary sm:ml-auto" @click="resume">Keep Pro</button>
                </div>

                <!-- Never tried it: the no-card trial first. Hidden just after checkout, until Stripe confirms the plan. -->
                <div v-if="!active && !justSubscribed && plan?.canStartTrial" class="mt-6 flex flex-wrap items-center gap-3">
                    <button type="button" class="btn-primary" :disabled="startingTrial" data-test="start-trial" @click="startTrial">
                        Start {{ plan.trialDays }}-day free trial
                    </button>
                    <p class="text-xs text-muted-foreground">No card needed. Afterwards you’re back on the free plan unless you upgrade.</p>
                </div>

                <!-- Not subscribed: choose and pay. One main button, so with a trial on offer this stays folded. -->
                <template v-if="!active && !justSubscribed && !plan?.subscribed">
                    <component :is="plan?.canStartTrial ? 'details' : 'div'" v-if="enabled" class="group mt-6">
                        <summary
                            v-if="plan?.canStartTrial"
                            class="mb-3 flex w-max max-w-full cursor-pointer list-none items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground"
                        >
                            <ChevronDown class="ic transition-transform group-open:rotate-180" />Or subscribe now and pay after the
                            {{ plan.trialDays }} days
                        </summary>
                        <div class="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="Billing period">
                            <label
                                v-for="p in ['monthly', 'yearly'] as const"
                                :key="p"
                                class="flex cursor-pointer items-center gap-3 rounded-lg p-4 transition-colors"
                                :class="period === p ? 'bg-primary-soft shadow-[inset_0_0_0_2px_var(--primary)]' : 'bg-pill hover:bg-pill-hover'"
                            >
                                <input v-model="period" type="radio" name="period" :value="p" class="check rounded-full" :data-test="`period-${p}`" />
                                <span>
                                    <span class="block font-medium"
                                        >{{ planPrice(p === 'monthly' ? prices.monthly : prices.yearly, currency) }} /
                                        {{ p === 'monthly' ? 'month' : 'year' }}</span
                                    >
                                    <span class="block text-xs text-muted-foreground">{{
                                        p === 'monthly' ? 'Cancel any time' : `Save ${saving}% against monthly`
                                    }}</span>
                                </span>
                            </label>
                        </div>
                        <div class="mt-4 flex flex-wrap items-center gap-3">
                            <button
                                type="button"
                                :class="plan?.canStartTrial ? 'btn-secondary' : 'btn-primary'"
                                :disabled="busy"
                                data-test="subscribe"
                                @click="subscribe"
                            >
                                Continue to payment
                            </button>
                            <p class="text-xs text-muted-foreground">Secure payment with Stripe. Prices in {{ currency }}.</p>
                        </div>
                    </component>
                    <p v-else-if="!plan?.canStartTrial" class="mt-6 text-sm text-muted-foreground">Upgrading opens soon.</p>
                </template>
            </section>

            <!-- Receipts -->
            <section v-if="hasCustomer" class="panel rise" style="--i: 3" aria-labelledby="h-receipts">
                <h2 id="h-receipts" class="ct mb-4"><Receipt aria-hidden="true" />Receipts</h2>
                <Deferred data="receipts">
                    <template #fallback>
                        <div class="grid gap-2">
                            <span v-for="n in 3" :key="n" class="skel h-5 w-full"></span>
                        </div>
                    </template>
                    <p v-if="receipts === null" class="text-sm text-muted-foreground">
                        Receipts couldn’t be loaded from Stripe right now. Please try again in a minute.
                    </p>
                    <p v-else-if="!receipts?.length" class="text-sm text-muted-foreground">No receipts yet.</p>
                    <div v-else class="@container relative -mx-2 overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="text-left text-xs text-muted-foreground @max-xl:sr-only">
                                <tr>
                                    <th class="px-2 py-2 font-medium">Date</th>
                                    <th class="px-2 py-2 text-right font-medium">Amount</th>
                                    <th class="px-2 py-2 font-medium">Receipt</th>
                                    <th class="px-2 py-2 font-medium">Status</th>
                                    <th class="px-2 py-2 text-right font-medium"><span class="sr-only">Download</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                <!-- Narrow: receipt, amount and download on one line, date and status below, so nothing scrolls out of sight -->
                                <tr
                                    v-for="r in receipts"
                                    :key="r.id"
                                    class="@max-xl:grid @max-xl:grid-cols-[1fr_auto_3rem] @max-xl:items-center @max-xl:py-2"
                                    data-test="receipt-row"
                                >
                                    <td class="px-2 py-3 whitespace-nowrap text-muted-foreground @max-xl:row-start-2 @max-xl:py-1">
                                        {{ formatDate(r.paidAt ?? r.date) }}
                                    </td>
                                    <td class="num px-2 py-3 text-right font-medium whitespace-nowrap @max-xl:col-start-2 @max-xl:py-1">
                                        {{ formatMoney(Math.abs(r.total), r.currency) }}<span v-if="r.total < 0" class="@max-xl:hidden"> credit</span>
                                    </td>
                                    <td class="px-2 py-3 whitespace-nowrap @max-xl:col-start-1 @max-xl:row-start-1 @max-xl:py-1">
                                        <Link :href="billingRoutes.receipt(r.id).url" class="font-medium text-primary hover:underline">{{
                                            r.number ?? 'View'
                                        }}</Link>
                                    </td>
                                    <td class="px-2 py-3 @max-xl:col-span-2 @max-xl:row-start-2 @max-xl:py-1 @max-xl:text-right">
                                        <span class="badge" :class="receiptStatus[r.status]?.badge ?? 'b-draft'">{{
                                            receiptStatus[r.status]?.label ?? r.status
                                        }}</span>
                                    </td>
                                    <td class="px-2 py-3 text-right @max-xl:col-start-3 @max-xl:row-start-1 @max-xl:py-0">
                                        <a
                                            :href="billingRoutes.receipt.pdf(r.id).url"
                                            class="inline-flex rounded-sm p-2 text-muted-foreground hover:bg-muted hover:text-foreground"
                                            :aria-label="`Download ${r.total < 0 ? 'credit note' : 'receipt'} ${r.number ?? ''} as PDF`"
                                            :title="'Download PDF'"
                                            data-test="receipt-download"
                                            ><Download class="ic"
                                        /></a>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </Deferred>
            </section>
        </div>

        <ConfirmDialog
            v-model:open="cancelling"
            title="Cancel Pro?"
            :description="`You keep every paid feature until ${formatDate(subscription?.renewsAt)}. After that the team moves to the free plan; nothing is deleted, and you can upgrade again any time.`"
            confirm-label="Cancel Pro"
            cancel-label="Keep Pro"
            @confirm="cancel"
        />
    </AuthenticatedLayout>
</template>
