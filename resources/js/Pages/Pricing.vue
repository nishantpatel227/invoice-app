<script setup lang="ts">
// Public pricing: free vs paid, monthly or yearly, the 30-day trial and questions. Owners upgrade straight to
// Stripe Checkout with the period picked here (BillingController::checkout).
import PublicFooter from '@/Components/PublicFooter.vue';
import PublicHeader from '@/Components/PublicHeader.vue';
import QuestionList from '@/Components/QuestionList.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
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
        a: 'Your account moves to the free plan. The end of a trial does not delete your records. You keep making unlimited invoices and PDFs for free. Upgrade any time to switch the paid features back on.',
    },
    {
        q: 'Is the free plan really free?',
        a: 'Yes. No card is required and your PDFs have no watermark. The free invoice generator on the home page needs no account at all.',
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
    <PublicLayout>
        <PublicHeader />

        <main class="relative mx-auto max-w-7xl px-3 pt-10 sm:px-8 sm:pt-20">
            <div class="hero-ink flex flex-wrap items-end justify-between gap-8 px-2 sm:px-0">
                <div class="max-w-2xl">
                    <h1 class="home-title page-title">Simple pricing</h1>
                    <p class="mt-5 text-lg text-pretty sm:text-xl">
                        Invoicing is free. Everything else is {{ formatMoney(prices.monthly, currency) }} a month, and you can try it free for
                        {{ trialDays }} days, no card needed.
                    </p>
                </div>
                <div class="grid grid-cols-2 gap-1 rounded-full bg-(--card) p-1.5 max-sm:w-full" role="group" aria-label="Billing period">
                    <button
                        v-for="p in ['monthly', 'yearly'] as const"
                        :key="p"
                        type="button"
                        class="min-h-11 rounded-full px-5 font-medium whitespace-nowrap transition-colors"
                        :class="period === p ? 'bg-(--cta) text-(--cta-foreground)' : 'text-foreground'"
                        :aria-pressed="period === p"
                        :data-test="`period-${p}`"
                        @click="period = p"
                    >
                        {{ p === 'monthly' ? 'Monthly' : `Yearly, save ${saving}%` }}
                    </button>
                </div>
            </div>

            <div class="mt-12 grid items-start gap-6 sm:mt-16 lg:grid-cols-[2fr_3fr]">
                <!-- Free -->
                <section class="sheet p-7! sm:p-10!" aria-labelledby="plan-free">
                    <div class="flex items-center justify-between gap-2">
                        <h2 id="plan-free" class="text-2xl font-semibold">Free</h2>
                        <span v-if="currentLabel === 'free'" class="rounded-full bg-muted px-3 py-1 text-sm font-medium">Your plan</span>
                    </div>
                    <p class="mt-1 text-muted-foreground">For sending invoices now and then.</p>
                    <p class="mt-5"><span class="price">$0</span></p>
                    <p class="mt-1 text-muted-foreground">No subscription required</p>
                    <ul class="mt-8 grid gap-3.5">
                        <li v-for="f in freeFeatures" :key="f" class="flex gap-3"><Check class="mt-0.5 h-5 w-5 shrink-0 text-primary" />{{ f }}</li>
                        <li class="flex gap-2 text-muted-foreground"><Minus class="mt-0.5 h-5 w-5 shrink-0" />Just you</li>
                    </ul>
                    <div class="pt-9">
                        <Link v-if="!user" :href="register().url" class="btn-duo quiet w-full">Create a free account</Link>
                        <Link v-else :href="dashboard().url" class="btn-duo quiet w-full">Go to your dashboard</Link>
                    </div>
                </section>

                <!-- Paid -->
                <section class="paid canopy" aria-labelledby="plan-paid">
                    <div class="flex items-center justify-between gap-2">
                        <h2 id="plan-paid" class="text-2xl font-semibold">Paid</h2>
                        <span v-if="currentLabel === 'paid'" class="rounded-full bg-primary px-3 py-1 text-sm font-medium text-primary-foreground"
                            >Your plan</span
                        >
                        <span
                            v-else-if="currentLabel === 'paid-trial'"
                            class="rounded-full bg-primary-soft px-3 py-1 text-sm font-medium text-primary-soft-foreground"
                            >On trial</span
                        >
                    </div>
                    <p class="mt-1 text-muted-foreground">For billing clients every month.</p>
                    <p class="mt-5">
                        <span class="price" data-test="paid-price">{{ paidPrice }}</span>
                        <span class="text-muted-foreground"> / {{ period === 'monthly' ? 'month' : 'year' }}</span>
                    </p>
                    <p class="mt-1 text-muted-foreground">
                        <template v-if="period === 'yearly'">{{ perMonthOnYearly }} a month, billed yearly. </template>{{ currency }}, plus sales tax
                        where it applies
                    </p>
                    <ul class="mt-8 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                        <li class="flex gap-3"><Check class="mt-0.5 h-5 w-5 shrink-0 text-primary" />Everything in Free</li>
                        <li v-for="f in paidFeatures" :key="f.key" class="flex gap-3">
                            <Check class="mt-0.5 h-5 w-5 shrink-0 text-primary" /><span
                                ><span class="font-medium">{{ f.label }}</span
                                ><span class="block text-[15px] text-muted-foreground">{{ f.description }}</span></span
                            >
                        </li>
                        <li class="flex gap-3"><Check class="mt-0.5 h-5 w-5 shrink-0 text-primary" />Up to {{ seats }} people</li>
                    </ul>
                    <div class="pt-9">
                        <Link v-if="paidAction.href" :href="paidAction.href" class="btn-duo w-full">{{ paidAction.label }}</Link>
                        <button
                            v-else-if="paidAction.upgrade"
                            type="button"
                            class="btn-duo w-full"
                            :disabled="busy"
                            data-test="upgrade"
                            @click="upgrade"
                        >
                            {{ paidAction.label }}
                        </button>
                        <button
                            v-else-if="paidAction.trial"
                            type="button"
                            class="btn-duo w-full"
                            :disabled="startingTrial"
                            data-test="start-trial"
                            @click="startTrial"
                        >
                            {{ paidAction.label }}
                        </button>
                        <button v-else type="button" class="btn-duo w-full" disabled>{{ paidAction.label }}</button>
                        <p v-if="paidAction.trial" class="mt-2 text-center text-sm text-muted-foreground">
                            No card needed.<template v-if="checkoutEnabled">
                                Or
                                <button type="button" class="underline underline-offset-2" :disabled="busy" data-test="upgrade" @click="upgrade">
                                    subscribe now</button
                                >; your first payment is after the {{ trialDays }} days.</template
                            >
                        </p>
                        <p v-else-if="paidAction.upgrade && plan?.onTrial" class="mt-2 text-center text-sm text-muted-foreground">
                            You won’t be charged until your trial ends.
                        </p>
                        <p v-else-if="user && !plan?.subscribed && !checkoutEnabled" class="mt-2 text-center text-sm text-muted-foreground">
                            Online checkout is on its way.<template v-if="plan?.onTrial"> Your trial keeps every paid feature until then.</template>
                            <template v-if="contactEmail">
                                Questions? <a :href="`mailto:${contactEmail}`" class="underline underline-offset-2">{{ contactEmail }}</a></template
                            >
                        </p>
                        <p v-else-if="!user" class="mt-2 text-center text-sm text-muted-foreground">No card needed for the trial.</p>
                    </div>
                </section>
            </div>

            <QuestionList class="mt-36 px-1 sm:mt-52 sm:px-0" :items="faqs" />
        </main>

        <PublicFooter />
    </PublicLayout>
</template>

<style scoped>
.paid {
    padding: 44px 28px 48px;
    border-radius: 72px 20px;
}
.price {
    font-family: 'Mona Sans Variable', var(--font-sans);
    font-size: 56px;
    font-stretch: 118%;
    font-weight: 700;
    line-height: 1.1;
    letter-spacing: -0.03em;
}
@media (min-width: 64rem) {
    .paid {
        padding: 64px 72px;
        border-radius: 160px 32px;
    }
}
</style>
