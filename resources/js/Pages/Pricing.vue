<script setup lang="ts">
// Public pricing: free vs paid, monthly or yearly, the 30-day trial and questions. Owners upgrade straight to
// Stripe Checkout with the period picked here (BillingController::checkout).
import AppFooter from '@/Components/AppFooter.vue';
import PublicHeader from '@/Components/PublicHeader.vue';
import { formatMoney } from '@/lib/money';
import { startTrial, startingTrial, yearlySaving } from '@/lib/plan';
import { dashboard, register } from '@/routes';
import billingRoutes from '@/routes/billing';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Check, Minus } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    prices: { monthly: number; yearly: number };
    currency: string;
    trialDays: number;
    seats: number;
    paidFeatures: { key: string; label: string; description: string }[];
    checkoutEnabled: boolean;
    contactEmail: string;
    canManage: boolean;
}>();

const page = usePage();
const user = computed(() => page.props.auth?.user);
const plan = computed(() => page.props.auth?.plan);

const period = ref<'monthly' | 'yearly'>('monthly');
const saving = computed(() => yearlySaving(props.prices.monthly, props.prices.yearly));
const paidPrice = computed(() => formatMoney(period.value === 'monthly' ? props.prices.monthly : props.prices.yearly, props.currency));
const perMonthOnYearly = computed(() => formatMoney(props.prices.yearly / 12, props.currency));

const freeFeatures = [
    'Unlimited invoices, saved to your account',
    'PDF download with your logo',
    'Taxes, discounts and shipping',
    'Duplicate past invoices',
    'Record payments by hand',
    'Search, trash and history',
];

// What the paid button does, depending on who's looking
const paidAction = computed<{ label: string; href?: string; upgrade?: boolean; trial?: boolean }>(() => {
    if (!user.value) return { label: `Start your ${props.trialDays}-day free trial`, href: register({ query: { trial: 1 } }).url };
    if (plan.value?.subscribed)
        return props.canManage ? { label: 'Manage billing', href: billingRoutes.show().url } : { label: 'You’re on the paid plan' };
    if (plan.value?.canStartTrial && props.canManage) return { label: `Start your ${props.trialDays}-day free trial`, trial: true };
    if (!props.checkoutEnabled) return { label: 'Upgrading opens soon' };
    if (!props.canManage) return { label: 'Ask the team owner to upgrade' };
    return { label: `Upgrade ${period.value === 'monthly' ? 'monthly' : 'yearly'}`, upgrade: true };
});
const busy = ref(false);
function upgrade() {
    busy.value = true;
    router.post(billingRoutes.checkout().url, { interval: period.value }, { onFinish: () => (busy.value = false) });
}
const currentLabel = computed(() => {
    if (!plan.value) return null;
    if (plan.value.onTrial) return 'paid-trial';
    return plan.value.name;
});

const faqs = computed(() => [
    {
        q: 'Do I need a card for the trial?',
        a: `No. Start your ${props.trialDays}-day free trial of the paid plan whenever you like: from this page, or from Billing once you have an account. Nothing is charged, and you don’t have to cancel anything. Each account gets one trial.`,
    },
    {
        q: 'What happens when the trial ends?',
        a: 'Your account moves to the free plan. Nothing is deleted: your invoices, clients, estimates and payments stay where they are. You keep making unlimited invoices and PDFs for free. Upgrade any time to switch the paid features back on.',
    },
    {
        q: 'Is the free plan really free?',
        a: 'Yes, with no time limit and no watermark on your PDFs. The free invoice generator on the home page needs no account at all.',
    },
    {
        q: 'Who counts as a person?',
        a: `Anyone who signs in to your team: you, plus up to ${props.seats - 1} others, such as your accountant or a teammate. Clients never need an account.`,
    },
    {
        q: 'Can I cancel?',
        a: 'Any time. You keep the paid features until the end of the month or year you’ve paid for, then move to the free plan.',
    },
    {
        q: 'How do I pay, and what about tax?',
        a: `By card, through Stripe. We never see your card number. Prices are in ${props.currency}; if GST or HST applies, it’s shown at checkout and on your receipt. Change your card or download receipts from Billing at any time.`,
    },
]);
</script>

<template>
    <Head title="Pricing" />
    <div class="min-h-dvh bg-background">
        <PublicHeader width="max-w-5xl" />

        <main class="mx-auto max-w-5xl px-6 py-12 sm:py-16">
            <div class="mx-auto max-w-2xl text-center">
                <h1 class="text-4xl font-semibold tracking-tight">Simple pricing</h1>
                <p class="mt-3 text-lg text-muted-foreground">
                    Invoicing is free. Everything else is {{ formatMoney(prices.monthly, currency) }} a month, and you can try it free for
                    {{ trialDays }} days, no card needed.
                </p>
            </div>

            <div class="mt-8 flex justify-center">
                <div class="grid grid-cols-2 gap-1 rounded-xl bg-muted p-1 text-sm" role="group" aria-label="Billing period">
                    <button
                        type="button"
                        class="rounded-lg px-4 py-2"
                        :class="period === 'monthly' ? 'bg-card font-medium shadow-sm' : 'text-muted-foreground'"
                        :aria-pressed="period === 'monthly'"
                        @click="period = 'monthly'"
                    >
                        Monthly
                    </button>
                    <button
                        type="button"
                        class="rounded-lg px-4 py-2"
                        :class="period === 'yearly' ? 'bg-card font-medium shadow-sm' : 'text-muted-foreground'"
                        :aria-pressed="period === 'yearly'"
                        data-test="period-yearly"
                        @click="period = 'yearly'"
                    >
                        Yearly <span class="text-primary">save {{ saving }}%</span>
                    </button>
                </div>
            </div>

            <div class="mt-8 grid gap-6 md:grid-cols-2">
                <!-- Free -->
                <section class="panel flex flex-col" aria-labelledby="plan-free">
                    <div class="flex items-center justify-between gap-2">
                        <h2 id="plan-free" class="text-xl font-semibold">Free</h2>
                        <span v-if="currentLabel === 'free'" class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium">Your plan</span>
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">For sending invoices now and then.</p>
                    <p class="mt-5"><span class="text-4xl font-semibold tracking-tight">$0</span></p>
                    <p class="text-sm text-muted-foreground">Free forever</p>
                    <ul class="mt-6 grid gap-2.5 text-sm">
                        <li v-for="f in freeFeatures" :key="f" class="flex gap-2"><Check class="mt-0.5 h-4 w-4 shrink-0 text-primary" />{{ f }}</li>
                        <li class="flex gap-2 text-muted-foreground"><Minus class="mt-0.5 h-4 w-4 shrink-0" />Just you</li>
                    </ul>
                    <div class="mt-auto pt-8">
                        <Link v-if="!user" :href="register().url" class="btn-secondary w-full">Create a free account</Link>
                        <Link v-else :href="dashboard().url" class="btn-secondary w-full">Go to your dashboard</Link>
                    </div>
                </section>

                <!-- Paid -->
                <section class="panel flex flex-col ring-2 ring-primary" aria-labelledby="plan-paid">
                    <div class="flex items-center justify-between gap-2">
                        <h2 id="plan-paid" class="text-xl font-semibold">Paid</h2>
                        <span v-if="currentLabel === 'paid'" class="rounded-full bg-primary px-2.5 py-0.5 text-xs font-medium text-primary-foreground"
                            >Your plan</span
                        >
                        <span
                            v-else-if="currentLabel === 'paid-trial'"
                            class="rounded-full bg-primary-soft px-2.5 py-0.5 text-xs font-medium text-primary-soft-foreground"
                            >On trial</span
                        >
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">For billing clients every month.</p>
                    <p class="mt-5">
                        <span class="text-4xl font-semibold tracking-tight" data-test="paid-price">{{ paidPrice }}</span>
                        <span class="text-muted-foreground"> / {{ period === 'monthly' ? 'month' : 'year' }}</span>
                    </p>
                    <p class="text-sm text-muted-foreground">
                        <template v-if="period === 'yearly'">{{ perMonthOnYearly }} a month, billed yearly. </template>{{ currency }}, plus sales tax
                        where it applies
                    </p>
                    <ul class="mt-6 grid gap-2.5 text-sm">
                        <li class="flex gap-2"><Check class="mt-0.5 h-4 w-4 shrink-0 text-primary" />Everything in Free</li>
                        <li v-for="f in paidFeatures" :key="f.key" class="flex gap-2">
                            <Check class="mt-0.5 h-4 w-4 shrink-0 text-primary" /><span
                                ><span class="font-medium">{{ f.label }}</span
                                ><span class="block text-muted-foreground">{{ f.description }}</span></span
                            >
                        </li>
                        <li class="flex gap-2"><Check class="mt-0.5 h-4 w-4 shrink-0 text-primary" />Up to {{ seats }} people</li>
                    </ul>
                    <div class="mt-auto pt-8">
                        <Link v-if="paidAction.href" :href="paidAction.href" class="btn-primary w-full">{{ paidAction.label }}</Link>
                        <button
                            v-else-if="paidAction.upgrade"
                            type="button"
                            class="btn-primary w-full"
                            :disabled="busy"
                            data-test="upgrade"
                            @click="upgrade"
                        >
                            {{ paidAction.label }}
                        </button>
                        <button
                            v-else-if="paidAction.trial"
                            type="button"
                            class="btn-primary w-full"
                            :disabled="startingTrial"
                            data-test="start-trial"
                            @click="startTrial"
                        >
                            {{ paidAction.label }}
                        </button>
                        <button v-else type="button" class="btn-primary w-full" disabled>{{ paidAction.label }}</button>
                        <p v-if="paidAction.trial" class="mt-2 text-center text-xs text-muted-foreground">
                            No card needed.<template v-if="checkoutEnabled">
                                Or
                                <button type="button" class="underline underline-offset-2" :disabled="busy" data-test="upgrade" @click="upgrade">
                                    subscribe now</button
                                >; your first payment is after the {{ trialDays }} days.</template
                            >
                        </p>
                        <p v-else-if="paidAction.upgrade && plan?.onTrial" class="mt-2 text-center text-xs text-muted-foreground">
                            You won’t be charged until your trial ends.
                        </p>
                        <p v-else-if="user && !plan?.subscribed && !checkoutEnabled" class="mt-2 text-center text-xs text-muted-foreground">
                            Online checkout is on its way.<template v-if="plan?.onTrial"> Your trial keeps every paid feature until then.</template>
                            <template v-if="contactEmail">
                                Questions? <a :href="`mailto:${contactEmail}`" class="underline underline-offset-2">{{ contactEmail }}</a></template
                            >
                        </p>
                        <p v-else-if="!user" class="mt-2 text-center text-xs text-muted-foreground">No card needed for the trial.</p>
                    </div>
                </section>
            </div>

            <section class="mx-auto mt-16 max-w-3xl" aria-labelledby="h-faq">
                <h2 id="h-faq" class="text-2xl font-semibold tracking-tight">Questions</h2>
                <div class="mt-6 divide-y divide-border rounded-2xl border border-border bg-card">
                    <details v-for="f in faqs" :key="f.q" class="group px-5 py-4">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-medium">
                            {{ f.q }}<span class="text-muted-foreground transition-transform group-open:rotate-45" aria-hidden="true">+</span>
                        </summary>
                        <p class="mt-2 text-sm text-muted-foreground">{{ f.a }}</p>
                    </details>
                </div>
            </section>
        </main>

        <AppFooter class="mx-auto max-w-5xl border-t border-border px-6 py-8" />
    </div>
</template>
