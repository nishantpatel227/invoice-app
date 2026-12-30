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
import {
    BellRing,
    CalendarClock,
    ChartColumn,
    Check,
    CreditCard,
    FileCheck,
    FileText,
    Link as LinkIcon,
    Mail,
    Package,
    Paperclip,
    PiggyBank,
    Receipt,
    Repeat,
    UserPlus,
    Users,
} from 'lucide-vue-next';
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

// Five short lines each; the section below the plans has the rest
const freeFeatures = ['Unlimited invoices', 'Email 10 invoices a day', '3 saved clients, 1 product', 'PDF with your logo', 'Just you'];
const paidHighlights = computed(() => [
    'Everything in Free',
    'Unlimited clients, products',
    'Unlimited email, online payments',
    'Reminders and recurring',
    `Up to ${props.seats} people`,
]);

// "What Pro adds": every feature in app/Enums/Feature.php sits in one group (PricingPerksTest checks)
const perkGroups = [
    { title: 'Get paid', icons: { online_payments: CreditCard, deposits: PiggyBank, reminders: BellRing, late_fees: CalendarClock } },
    { title: 'Keep clients close', icons: { estimates: FileCheck, emailing: Mail, portal: LinkIcon, statements: FileText } },
    { title: 'Stop retyping', icons: { clients: Users, products: Package, recurring: Repeat, attachments: Paperclip } },
    { title: 'Know your numbers', icons: { reports: ChartColumn, expenses: Receipt, teams: UserPlus } },
];
const perks = computed(() =>
    perkGroups.map(({ title, icons }) => ({
        title,
        items: Object.entries(icons).flatMap(([key, icon]) => props.paidFeatures.filter((f) => f.key === key).map((f) => ({ ...f, icon }))),
    })),
);

// What the paid button does, depending on who's looking
const paidAction = computed<{ label: string; href?: string; upgrade?: boolean; trial?: boolean }>(() => {
    if (!user.value) return { label: `Start your ${props.trialDays}-day free trial`, href: register({ query: { trial: 1 } }).url };
    if (plan.value?.subscribed) return props.canManage ? { label: 'Manage billing', href: billingRoutes.show().url } : { label: 'You’re on Pro' };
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
        a: `No. Start your ${props.trialDays}-day free trial of Pro whenever you like: from this page, or from Billing once you have an account. Nothing is charged, and you don’t have to cancel anything. Each account gets one trial.`,
    },
    {
        q: 'What happens when the trial ends?',
        a: 'Your account moves to the free plan. The end of a trial doesn’t delete your records. You keep making unlimited invoices and PDFs, and emailing up to 10 invoices a day, for free, with your 3 newest clients and newest product. Upgrade any time to switch the paid features back on.',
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
    <Head title="Invoicing software pricing" />
    <PublicLayout>
        <PublicHeader />

        <main class="relative mx-auto max-w-7xl px-4 pt-6 sm:px-8 sm:pt-6">
            <div class="hero-ink flex flex-wrap items-end justify-between gap-6">
                <div class="max-w-2xl">
                    <h1 class="home-title">Simple pricing for invoicing</h1>
                    <p class="mt-3 text-lg text-pretty">Invoicing is free. Try everything else free for {{ trialDays }} days.</p>
                </div>
                <!-- The same switch as in the app: a 12px track, the choice in the third colour (#179) -->
                <div class="grid grid-cols-2 gap-1 rounded-md bg-card p-2 max-sm:w-full" role="group" aria-label="Billing period">
                    <button
                        v-for="p in ['monthly', 'yearly'] as const"
                        :key="p"
                        type="button"
                        class="min-h-12 rounded-sm px-2 font-medium whitespace-nowrap transition-colors sm:px-6"
                        :class="period === p ? 'bg-highlight text-highlight-foreground' : 'text-foreground'"
                        :aria-pressed="period === p"
                        :data-test="`period-${p}`"
                        @click="period = p"
                    >
                        {{ p === 'monthly' ? 'Monthly' : `Yearly, save ${saving}%` }}
                    </button>
                </div>
            </div>

            <div class="mt-8 grid gap-4 md:grid-cols-2 md:gap-6">
                <!-- Free -->
                <section class="plan sheet" aria-labelledby="plan-free">
                    <div class="flex items-center justify-between gap-2">
                        <h2 id="plan-free" class="text-2xl font-semibold">Free</h2>
                        <span v-if="currentLabel === 'free'" class="rounded-full bg-muted px-3 py-1 text-sm font-medium">Your plan</span>
                    </div>
                    <p class="mt-1 text-muted-foreground">For sending invoices now and then.</p>
                    <p class="mt-4"><span class="price">$0</span></p>
                    <p class="mt-1 text-muted-foreground">No subscription required</p>
                    <ul class="ticks">
                        <li v-for="f in freeFeatures" :key="f"><Check class="ic-md text-primary" />{{ f }}</li>
                    </ul>
                    <div class="mt-auto pt-6">
                        <Link v-if="!user" :href="register().url" class="btn-duo quiet w-full">Create a free account</Link>
                        <Link v-else :href="dashboard().url" class="btn-duo quiet w-full">Go to your dashboard</Link>
                        <p v-if="!user" class="mt-2 text-center text-sm text-muted-foreground">No card needed.</p>
                    </div>
                </section>

                <!-- Paid -->
                <section class="plan canopy" aria-labelledby="plan-paid">
                    <div class="flex items-center justify-between gap-2">
                        <h2 id="plan-paid" class="text-2xl font-semibold">Pro</h2>
                        <span
                            v-if="currentLabel === 'paid' || currentLabel === 'paid-trial'"
                            class="rounded-full bg-primary-soft px-3 py-1 text-sm font-medium text-primary-soft-foreground"
                            >{{ currentLabel === 'paid' ? 'Your plan' : 'On trial' }}</span
                        >
                    </div>
                    <p class="mt-1 text-muted-foreground">For billing clients every month.</p>
                    <p class="mt-4">
                        <span class="price" data-test="paid-price">{{ paidPrice }}</span>
                        <span class="text-muted-foreground"> / {{ period === 'monthly' ? 'month' : 'year' }}</span>
                    </p>
                    <p class="mt-1 text-muted-foreground">
                        <template v-if="period === 'yearly'">{{ perMonthOnYearly }} a month, billed yearly. </template>{{ currency }}, plus sales tax
                        where it applies
                    </p>
                    <ul class="ticks">
                        <li v-for="f in paidHighlights" :key="f"><Check class="ic-md text-primary" />{{ f }}</li>
                    </ul>
                    <div class="mt-auto pt-6">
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

            <section class="mt-16 sm:mt-24" aria-labelledby="h-features">
                <h2 id="h-features" class="home-title">What Pro adds</h2>
                <div class="perks">
                    <section v-for="(g, i) in perks" :key="g.title" :class="i === 0 ? 'band canopy' : 'light'">
                        <h3>{{ g.title }}</h3>
                        <ul>
                            <li v-for="f in g.items" :key="f.key">
                                <span class="mark"><component :is="f.icon" aria-hidden="true" /></span>
                                <div>
                                    <h4 class="font-semibold">{{ f.label }}</h4>
                                    <p class="mt-1 text-base text-pretty text-muted-foreground max-sm:hidden">{{ f.description }}</p>
                                </div>
                            </li>
                        </ul>
                    </section>
                </div>
            </section>

            <QuestionList class="mt-16 sm:mt-24" title="Pricing questions" intro="Short answers about the trial, plans and payment." :items="faqs" />
        </main>

        <PublicFooter />
    </PublicLayout>
</template>

<style scoped>
/* Both plans: same size, same shape, so the price and button line up */
.plan {
    display: flex;
    flex-direction: column;
    padding: 24px;
    border-radius: var(--radius-xl);
}
.price {
    font-family: var(--font-display);
    font-size: 52px;
    font-stretch: 118%;
    font-weight: 700;
    line-height: 1.1;
    letter-spacing: -0.03em;
}
.ticks {
    display: grid;
    gap: 10px 20px;
    margin-top: 20px;
}
.ticks li {
    display: flex;
    align-items: center;
    gap: 10px;
}
/* What Pro adds: four groups with icons, getting paid first on the dark blue band (pale blue at night) */
.perks {
    display: grid;
    gap: 16px;
    margin-top: 32px;
}
.perks > section {
    padding: 24px 20px;
    border-radius: var(--radius-xl);
    box-shadow: var(--shadow-panel);
}
.perks > .light {
    background: var(--card);
}
.perks h3 {
    font-family: var(--font-display);
    font-size: 24px;
    font-stretch: 118%;
    font-weight: 700;
    line-height: 1.2;
    letter-spacing: -0.02em;
}
.perks ul {
    display: grid;
    gap: 16px 32px;
    margin-top: 20px;
}
.perks li {
    display: flex;
    align-items: center;
    gap: 12px;
}
.mark {
    display: grid;
    flex: none;
    place-items: center;
    width: 44px;
    height: 44px;
    border-radius: 14px 4px;
    background: var(--accent-soft);
    color: var(--accent-soft-foreground);
}
.canopy .mark {
    background: var(--muted);
    color: var(--ice);
}
[data-theme='dark'] .canopy .mark {
    color: var(--navy);
}
.mark svg {
    width: 22px;
    height: 22px;
}
@media (min-width: 40rem) {
    .perks {
        gap: 24px;
        margin-top: 48px;
    }
    .perks > section {
        padding: 32px 36px;
    }
    .perks ul {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 24px 32px;
    }
    .perks li {
        align-items: flex-start;
    }
}
@media (min-width: 48rem) {
    .plan {
        padding: 28px 36px;
    }
}
@media (min-width: 64rem) {
    .ticks {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .perks {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
</style>
