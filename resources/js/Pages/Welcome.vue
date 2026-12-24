<script setup lang="ts">
// The home page is the free invoice generator: the editor first, then how it works,
// questions and what an account adds. Signed-in users go to their dashboard instead.
import AppFooter from '@/Components/AppFooter.vue';
import GuestInvoiceEditor from '@/Components/guest/GuestInvoiceEditor.vue';
import ThemeSwitch from '@/Components/ui/ThemeSwitch.vue';
import InvoLeafLogo from '@/Components/InvoLeafLogo.vue';
import { login, pricing, register } from '@/routes';
import type { TaxCodes } from '@/types';
import '@fontsource-variable/mona-sans/wdth.css';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, BarChart3, Bell, CreditCard, Plus, Repeat, Users } from 'lucide-vue-next';

defineProps<{ canRegister?: boolean; taxCodes: TaxCodes }>();

// Moves to the first field, which also stops the example
const start = () => document.getElementById('guest-from-name')?.focus();

// The buttons' second colour spreads from where the pointer comes in or presses
function aimButton(event: PointerEvent) {
    const button = (event.target as HTMLElement).closest<HTMLElement>('.btn-duo');
    if (!button || button.contains(event.relatedTarget as Node | null)) return;
    const box = button.getBoundingClientRect();
    button.style.setProperty('--x', `${event.clientX - box.left}px`);
    button.style.setProperty('--y', `${event.clientY - box.top}px`);
}

const steps = [
    { title: 'Add your details', text: 'Your business name, address, tax number and logo.' },
    { title: 'Add your client and what you charged', text: 'Line items with quantity and rate. Tax is worked out for you.' },
    { title: 'Download the PDF', text: 'Save it and send it to your client.' },
];

const faqs = [
    {
        q: 'Is it really free?',
        a: 'Yes. Making and downloading invoices here is free, with no account and no watermark on your PDF.',
    },
    {
        q: 'Do you keep my invoice?',
        a: 'No. What you type stays in your own browser, so it’s still here if you close the tab. It’s sent to our server only to make the PDF, and isn’t stored there. Up to 50 invoices are kept under “Your invoices”, where you can reopen, copy or delete them.',
    },
    {
        q: 'Can I add tax, discounts and shipping?',
        a: 'Yes. Add tax to the whole invoice or line by line, with its own name and rate if you need one, plus a discount and shipping, in your currency. The totals are worked out for you.',
    },
    {
        q: 'Can I add my logo?',
        a: 'Yes, a PNG or JPEG up to 500 KB. Like the rest of your invoice, it stays in your browser.',
    },
    {
        q: 'Why create an account?',
        a: 'To keep every invoice in one place and find it later, duplicate past invoices and come back to them from any device.',
    },
];

const accountFeatures = [
    { icon: Users, title: 'Clients', text: 'Save clients once and bill them again in a few clicks.' },
    { icon: CreditCard, title: 'Get paid online', text: 'A Pay now button on every invoice, marked paid for you.' },
    { icon: Bell, title: 'Automatic reminders', text: 'Polite emails go out when an invoice is overdue.' },
    { icon: Repeat, title: 'Recurring invoices', text: 'Retainers and subscriptions created and sent on schedule.' },
    { icon: BarChart3, title: 'Reports for tax time', text: 'Tax collected, who owes what, and sales by client.' },
];
</script>

<template>
    <Head title="Free Invoice Generator" />
    <div class="app-bg home relative min-h-dvh overflow-x-clip" @pointerover="aimButton" @pointerout="aimButton" @pointerdown="aimButton">
        <!-- Sheets of blue paper, light into dark, the last one in the page's own colour -->
        <svg class="hero-field" viewBox="0 0 1440 700" preserveAspectRatio="none" aria-hidden="true">
            <defs>
                <linearGradient v-for="n in 4" :id="`sheet-${n}`" :key="n" x1="0" y1="0" x2="1" y2="0.6">
                    <stop offset="0" :style="{ stopColor: `var(--sheet-${n}a)` }" />
                    <stop offset="1" :style="{ stopColor: `var(--sheet-${n}b)` }" />
                </linearGradient>
                <filter id="sheet-shadow" color-interpolation-filters="sRGB" x="-10%" y="-20%" width="120%" height="140%">
                    <feDropShadow dx="0" dy="-10" stdDeviation="16" flood-color="#0f4fa8" flood-opacity="0.3" />
                </filter>
            </defs>
            <rect width="1440" height="700" fill="url(#sheet-1)" />
            <g filter="url(#sheet-shadow)"><path fill="url(#sheet-2)" d="M-60 470C240 500 470 420 700 270S1180 -10 1500 40V760H-60Z" /></g>
            <g filter="url(#sheet-shadow)"><path fill="url(#sheet-3)" d="M-60 570C260 600 560 540 820 400S1260 190 1500 230V760H-60Z" /></g>
            <g filter="url(#sheet-shadow)"><path fill="url(#sheet-4)" d="M-60 640C300 660 640 640 920 540S1320 400 1500 420V760H-60Z" /></g>
            <path style="fill: var(--page)" d="M-60 690C340 706 760 690 1040 640S1380 580 1500 590V760H-60Z" />
        </svg>
        <header class="hero-ink relative z-10 mx-auto flex w-full max-w-7xl items-center justify-between px-5 py-3 sm:px-8 sm:py-5">
            <Link href="/" class="shrink-0" aria-label="InvoLeaf home"><InvoLeafLogo class="h-7 w-auto" /></Link>
            <nav class="flex items-center gap-1 text-[15px] font-medium sm:gap-3" aria-label="Account">
                <Link :href="pricing().url" class="inline-flex min-h-11 items-center px-3 underline-offset-4 hover:underline">Pricing</Link>
                <Link :href="login().url" class="btn-duo h-10! text-[15px]!">Sign in</Link>
            </nav>
        </header>

        <main class="relative mx-auto max-w-7xl px-3 pb-20 sm:px-8">
            <GuestInvoiceEditor :tax-codes="taxCodes">
                <div class="hero-ink px-2 pt-6 pb-8 sm:px-0 sm:pt-12 lg:pb-14">
                    <h1 class="hero-title rise" style="--i: 1">Free invoice generator</h1>
                    <div class="rise mt-5 gap-12 sm:mt-7 lg:flex lg:items-center" style="--i: 2">
                        <p class="max-w-[34rem] text-lg leading-snug text-pretty sm:text-[22px]">
                            Type right on the invoice, then download the PDF. No sign-up, no watermark.
                        </p>
                        <button type="button" class="btn-duo quiet mt-6 lg:mt-0" data-test="start" @click="start">Start your invoice</button>
                    </div>
                </div>
            </GuestInvoiceEditor>
        </main>

        <div class="mx-auto grid max-w-7xl gap-20 px-4 pb-20 sm:gap-28 sm:px-8 sm:pb-28">
            <!-- How it works -->
            <section aria-labelledby="h-steps">
                <h2 id="h-steps" class="text-3xl font-semibold tracking-tight sm:text-4xl">How it works</h2>
                <ol class="mt-8 grid gap-8 md:grid-cols-3">
                    <li v-for="s in steps" :key="s.title" class="border-t-2 border-primary pt-5">
                        <h3 class="text-lg font-semibold">{{ s.title }}</h3>
                        <p class="mt-1.5 text-muted-foreground">{{ s.text }}</p>
                    </li>
                </ol>
            </section>

            <!-- What an account adds -->
            <section class="grid gap-10 rounded-3xl canopy px-6 py-10 sm:p-12 lg:grid-cols-2 lg:gap-16" aria-labelledby="h-account">
                <div>
                    <h2 id="h-account" class="text-4xl leading-[1.05] font-semibold tracking-[-0.03em] sm:text-5xl">Billing clients every month?</h2>
                    <p class="mt-5 max-w-md text-lg text-muted-foreground">
                        Create a free account to keep your invoices in one place. When you need more, try the paid plan free for 30 days, no card
                        needed.
                    </p>
                    <div class="mt-8 flex flex-wrap items-center gap-3">
                        <Link v-if="canRegister" :href="register().url" class="btn-white max-sm:w-full"
                            >Create an account<ArrowRight class="ic"
                        /></Link>
                        <Link
                            :href="pricing().url"
                            class="inline-flex min-h-11 items-center justify-center rounded-lg px-4 font-medium hover:bg-muted max-sm:w-full"
                            >See pricing</Link
                        >
                    </div>
                </div>
                <ul class="divide-y divide-border">
                    <li v-for="f in accountFeatures" :key="f.title" class="flex gap-4 py-4 first:pt-0 last:pb-0">
                        <component :is="f.icon" class="mt-0.5 h-5 w-5 shrink-0 text-[#7fdcff]" aria-hidden="true" />
                        <div>
                            <h3 class="font-semibold">{{ f.title }}</h3>
                            <p class="text-sm text-muted-foreground">{{ f.text }}</p>
                        </div>
                    </li>
                </ul>
            </section>

            <!-- Questions -->
            <section class="grid gap-8 lg:grid-cols-[1fr_1.6fr]" aria-labelledby="h-faq">
                <h2 id="h-faq" class="text-3xl font-semibold tracking-tight sm:text-4xl">Questions</h2>
                <div class="divide-y divide-border border-y border-border">
                    <details v-for="f in faqs" :key="f.q" class="group">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-5 text-lg font-medium">
                            {{ f.q }}<Plus class="h-5 w-5 shrink-0 text-primary transition-transform group-open:rotate-45" aria-hidden="true" />
                        </summary>
                        <p class="max-w-2xl pb-6 text-muted-foreground">{{ f.a }}</p>
                    </details>
                </div>
            </section>
        </div>

        <div class="border-t border-border">
            <AppFooter class="mx-auto max-w-7xl px-4 pt-8 pb-28 sm:px-8 lg:pb-8" />
        </div>

        <!-- Day and night, always within thumb's reach -->
        <div class="theme-dock"><ThemeSwitch /></div>
    </div>
</template>
