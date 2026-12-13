<script setup lang="ts">
// Settings › Billing (owners): the team's plan, subscribing with Stripe Checkout, monthly/yearly, cancelling,
// the card and receipts (Stripe's billing portal). The webhook keeps the plan in step (BillingWebhookController).
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import { formatDate } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { daysLeft, startTrial, startingTrial, yearlySaving } from '@/lib/plan';
import { plural } from '@/lib/utils';
import { pricing } from '@/routes';
import billingRoutes from '@/routes/billing';
import { Deferred, Link, router, usePage } from '@inertiajs/vue3';
import { CircleAlert, CreditCard, ExternalLink, Receipt, Sparkles } from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref } from 'vue';

interface Subscription {
    status: string;
    interval: 'month' | 'year' | null;
    renewsAt: string | null;
    cancels: boolean;
    paymentFailedAt: string | null;
}
interface ReceiptRow {
    number: string | null;
    date: string;
    total: number;
    currency: string;
    status: string;
    url: string | null;
    pdf: string | null;
}

const props = defineProps<{
    subscription: Subscription | null;
    prices: { monthly: number; yearly: number };
    currency: string;
    enabled: boolean;
    hasCustomer: boolean;
    justSubscribed: boolean;
    receipts?: ReceiptRow[] | null;
}>();

const page = usePage();
const plan = computed(() => page.props.auth.plan);
const team = computed(() => page.props.auth.team);

const active = computed(() => !!props.subscription && ['trialing', 'active', 'past_due'].includes(props.subscription.status));
const pastDue = computed(() => props.subscription?.status === 'past_due');
const saving = computed(() => yearlySaving(props.prices.monthly, props.prices.yearly));
const intervalPrice = computed(() =>
    formatMoney(props.subscription?.interval === 'year' ? props.prices.yearly : props.prices.monthly, props.currency),
);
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

const statusLabel: Record<string, string> = { paid: 'Paid', open: 'Due', void: 'Void', uncollectible: 'Unpaid' };
</script>

<template>
    <AuthenticatedLayout title="Billing" :subtitle="`Plan and payments for ${team?.name ?? 'your team'}`">
        <div class="grid max-w-4xl gap-5">
            <div
                v-if="justSubscribed"
                class="rise flex items-center gap-3 rounded-xl bg-primary-soft px-4 py-3 text-sm text-primary-soft-foreground"
                style="--i: 1"
                role="status"
            >
                <Sparkles class="ic shrink-0" />
                <span v-if="active">Thank you! You’re on the paid plan.</span>
                <span v-else>Thank you! Your payment went through. Your plan updates in a moment.</span>
            </div>

            <div
                v-if="pastDue"
                class="flex items-center gap-3 rounded-xl border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm"
                role="alert"
            >
                <CircleAlert class="ic shrink-0 text-destructive" />
                <span class="flex-1"
                    >Your last payment didn’t go through. Update your card so the paid plan carries on. Stripe tries again for you.</span
                >
                <button type="button" class="btn-primary btn-sm" :disabled="busy" @click="openPortal">Update card</button>
            </div>

            <!-- The plan -->
            <section class="panel rise" style="--i: 2" aria-labelledby="h-plan">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 id="h-plan" class="flex items-center gap-2 font-semibold"><Sparkles class="h-4 w-4 text-muted-foreground" />Your plan</h3>
                        <p class="mt-1 text-2xl font-semibold tracking-tight" data-test="plan-name">
                            <template v-if="active">Paid · {{ subscription?.interval === 'year' ? 'yearly' : 'monthly' }}</template>
                            <template v-else-if="plan?.subscribed">Paid</template>
                            <template v-else-if="plan?.onTrial">Free trial of the paid plan</template>
                            <template v-else>Free</template>
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            <template v-if="active && subscription?.cancels">
                                Cancelled. You keep the paid plan until {{ formatDate(subscription.renewsAt) }}, then move to the free plan.
                            </template>
                            <template v-else-if="active && subscription?.status === 'trialing'">
                                Your first payment of {{ intervalPrice }} is on {{ formatDate(subscription.renewsAt) }}, when your trial ends.
                            </template>
                            <template v-else-if="active">Renews on {{ formatDate(subscription?.renewsAt) }} for {{ intervalPrice }}.</template>
                            <template v-else-if="plan?.subscribed">Set up by InvoFlow, with nothing to pay.</template>
                            <template v-else-if="plan?.onTrial">
                                {{ trialDays > 0 ? `${plural(trialDays, 'day')} left (ends ${formatDate(plan.trialEndsAt)})` : 'Ends today' }}.
                                Subscribe now and you won’t be charged until the trial ends.
                            </template>
                            <template v-else-if="plan?.canStartTrial">
                                Unlimited invoices and PDFs. Try clients, estimates, emailing, reminders and more free for {{ plan.trialDays }} days,
                                no card needed.
                            </template>
                            <template v-else>Unlimited invoices and PDFs. Upgrade for clients, estimates, emailing, reminders and more.</template>
                        </p>
                    </div>
                    <Link :href="pricing().url" class="btn-secondary btn-sm">Compare plans</Link>
                </div>

                <!-- Subscribed: switch, cancel, card -->
                <div v-if="active" class="mt-6 flex flex-wrap gap-2 border-t border-border pt-5">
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
                        <button type="button" class="btn-ghost text-destructive sm:ml-auto" @click="cancelling = true">Cancel plan</button>
                    </template>
                    <button v-else type="button" class="btn-primary sm:ml-auto" @click="resume">Keep the paid plan</button>
                </div>

                <!-- Never tried it: the no-card trial first -->
                <div v-if="!active && plan?.canStartTrial" class="mt-6 flex flex-wrap items-center gap-3 border-t border-border pt-5">
                    <button type="button" class="btn-primary" :disabled="startingTrial" data-test="start-trial" @click="startTrial">
                        Start {{ plan.trialDays }}-day free trial
                    </button>
                    <p class="text-xs text-muted-foreground">No card needed. Afterwards you’re back on the free plan unless you upgrade.</p>
                </div>

                <!-- Not subscribed: choose and pay -->
                <div v-if="!active && !plan?.subscribed" class="mt-6 border-t border-border pt-5">
                    <p v-if="plan?.canStartTrial" class="mb-3 text-sm font-medium">
                        Or subscribe now. Your first payment is after the {{ plan.trialDays }} days.
                    </p>
                    <div class="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="Billing period">
                        <label
                            v-for="p in ['monthly', 'yearly'] as const"
                            :key="p"
                            class="flex cursor-pointer items-center gap-3 rounded-xl border p-4 transition-colors"
                            :class="period === p ? 'border-primary bg-primary/5' : 'border-border hover:bg-muted'"
                        >
                            <input v-model="period" type="radio" name="period" :value="p" class="accent-(--primary)" :data-test="`period-${p}`" />
                            <span>
                                <span class="block font-medium"
                                    >{{ formatMoney(p === 'monthly' ? prices.monthly : prices.yearly, currency) }} /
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
                            :disabled="!enabled || busy"
                            data-test="subscribe"
                            @click="subscribe"
                        >
                            {{ enabled ? 'Continue to payment' : 'Upgrading opens soon' }}
                        </button>
                        <p class="text-xs text-muted-foreground">
                            <template v-if="enabled">Secure payment with Stripe. Prices in {{ currency }}.</template>
                            <template v-else>Online checkout isn’t switched on yet.</template>
                        </p>
                    </div>
                </div>
            </section>

            <!-- Receipts -->
            <section v-if="hasCustomer" class="panel rise" style="--i: 3" aria-labelledby="h-receipts">
                <h3 id="h-receipts" class="mb-4 flex items-center gap-2 font-semibold"><Receipt class="h-4 w-4 text-muted-foreground" />Receipts</h3>
                <Deferred data="receipts">
                    <template #fallback>
                        <div class="grid gap-2">
                            <span v-for="n in 3" :key="n" class="skel h-5 w-full"></span>
                        </div>
                    </template>
                    <p v-if="receipts === null" class="text-sm text-muted-foreground">
                        Receipts couldn’t be loaded from Stripe right now. Try again later, or open card and billing details.
                    </p>
                    <p v-else-if="!receipts?.length" class="text-sm text-muted-foreground">No receipts yet.</p>
                    <ul v-else class="divide-y divide-border text-sm">
                        <li v-for="r in receipts" :key="(r.number ?? '') + r.date" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-2.5">
                            <span class="w-28 text-muted-foreground">{{ formatDate(r.date) }}</span>
                            <span class="flex-1 font-medium">{{ formatMoney(r.total, r.currency) }}</span>
                            <span class="text-muted-foreground">{{ statusLabel[r.status] ?? r.status }}</span>
                            <a
                                v-if="r.url"
                                :href="r.url"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-1 text-primary hover:underline"
                                >View<ExternalLink class="h-3.5 w-3.5"
                            /></a>
                            <a v-if="r.pdf" :href="r.pdf" class="text-primary hover:underline">PDF</a>
                        </li>
                    </ul>
                </Deferred>
            </section>
        </div>

        <ConfirmDialog
            v-model:open="cancelling"
            title="Cancel the paid plan?"
            :description="`You keep every paid feature until ${formatDate(subscription?.renewsAt)}. After that the team moves to the free plan; nothing is deleted, and you can upgrade again any time.`"
            confirm-label="Cancel plan"
            @confirm="cancel"
        />
    </AuthenticatedLayout>
</template>
