<script setup lang="ts">
// The home page is the free invoice generator: the editor first, then how it works,
// Canadian taxes, questions and what an account adds. Signed-in users go to their dashboard instead.
import AppFooter from '@/Components/AppFooter.vue';
import GuestInvoiceEditor from '@/Components/guest/GuestInvoiceEditor.vue';
import InvoFlowLogo from '@/Components/InvoFlowLogo.vue';
import { login, pricing, register } from '@/routes';
import type { TaxCodes } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, BarChart3, Bell, CircleCheck, CreditCard, Repeat, Users } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{ canRegister?: boolean; taxCodes: TaxCodes }>();

const highlights = ['No sign-up', 'Canadian taxes built in', 'Kept in your browser, not on our servers'];

const steps = [
    { title: 'Add your details', text: 'Your business name, address, tax number and logo.' },
    { title: 'Add your client and what you charged', text: 'Line items with quantity and rate. Tax is worked out for you.' },
    { title: 'Download the PDF', text: 'Check the live preview, download, and send it to your client.' },
];

// Canadian rates, straight from the same tax settings the editor uses
const canadianTaxes = computed(() =>
    Object.entries(props.taxCodes)
        .filter(([code]) => !['none', 'custom'].includes(code))
        .map(([, tax]) => tax.label),
);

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
        q: 'Which taxes can I add?',
        a: 'GST, HST, PST, RST and QST at the current Canadian rates, on the whole invoice or line by line. Check with the CRA or your accountant if you’re not sure your work is taxable.',
    },
    {
        q: 'I’m not in Canada. Can I still use it?',
        a: 'Yes. Pick “Custom rate” to add VAT, US sales tax or any other tax with its own name and rate, and choose your currency.',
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
    <Head title="Free Invoice Generator for Canada" />
    <div class="min-h-dvh bg-background">
        <!-- Intro -->
        <section class="glass-brand relative overflow-hidden">
            <div class="hdr-glow"></div>
            <header class="relative mx-auto flex w-full max-w-7xl items-center justify-between px-4 py-4 sm:px-8">
                <Link href="/" class="rounded-xl bg-white px-3 py-2 text-slate-900" aria-label="InvoFlow home"
                    ><InvoFlowLogo class="h-7 w-auto"
                /></Link>
                <nav class="flex items-center gap-1 sm:gap-2" aria-label="Account">
                    <Link
                        :href="pricing().url"
                        class="inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-medium text-white hover:bg-white/10"
                        >Pricing</Link
                    >
                    <Link
                        :href="login().url"
                        class="inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-medium text-white hover:bg-white/10"
                        >Sign in</Link
                    >
                    <Link v-if="canRegister" :href="register().url" class="btn-on-brand hidden sm:inline-flex">Create account</Link>
                </nav>
            </header>
            <div class="relative mx-auto w-full max-w-7xl px-4 pt-4 pb-10 sm:px-8 sm:pt-6 sm:pb-12">
                <h1 class="rise text-4xl leading-[1.09] font-semibold tracking-tight sm:text-5xl" style="--i: 1">Free invoice generator</h1>
                <p class="rise mt-4 max-w-2xl text-lg text-white/85" style="--i: 2">
                    Make a professional invoice on your phone or computer and download it as a PDF.
                </p>
                <ul class="rise mt-5 flex flex-wrap gap-x-6 gap-y-2 text-sm text-white/85" style="--i: 3">
                    <li v-for="h in highlights" :key="h" class="flex items-center gap-2"><CircleCheck class="h-4 w-4 text-sky-200" />{{ h }}</li>
                </ul>
            </div>
        </section>

        <!-- The editor -->
        <main class="mx-auto max-w-7xl px-4 pt-8 pb-16 sm:px-8">
            <GuestInvoiceEditor :tax-codes="taxCodes" />
        </main>

        <!-- How it works -->
        <section class="border-y border-border bg-muted/40" aria-labelledby="h-steps">
            <div class="mx-auto max-w-6xl px-6 py-16">
                <h2 id="h-steps" class="text-3xl font-semibold tracking-tight">How it works</h2>
                <ol class="mt-10 grid gap-8 md:grid-cols-3">
                    <li v-for="(s, i) in steps" :key="s.title">
                        <span class="grid h-9 w-9 place-items-center rounded-full bg-primary text-sm font-semibold text-primary-foreground">{{
                            i + 1
                        }}</span>
                        <h3 class="mt-4 font-semibold">{{ s.title }}</h3>
                        <p class="mt-1.5 text-sm text-muted-foreground">{{ s.text }}</p>
                    </li>
                </ol>
            </div>
        </section>

        <!-- Canadian taxes -->
        <section class="mx-auto max-w-6xl px-6 py-16" aria-labelledby="h-taxes">
            <h2 id="h-taxes" class="text-3xl font-semibold tracking-tight">Canadian sales tax, already set up</h2>
            <p class="mt-3 max-w-2xl text-muted-foreground">
                Pick your province’s tax for the whole invoice or for each line. GST and provincial taxes show as separate lines, the way your clients
                and the CRA expect.
            </p>
            <ul class="mt-8 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="label in canadianTaxes" :key="label" class="panel flex items-center gap-2 p-3 text-sm">
                    <CircleCheck class="h-4 w-4 shrink-0 text-primary" />{{ label }}
                </li>
            </ul>
            <p class="mt-4 text-xs text-muted-foreground">
                Rates as of 2025. Outside Canada? Use a custom rate for VAT or sales tax. This isn’t tax advice: ask the CRA or your accountant if
                you’re unsure.
            </p>
        </section>

        <!-- Questions -->
        <section class="border-y border-border bg-muted/40" aria-labelledby="h-faq">
            <div class="mx-auto max-w-3xl px-6 py-16">
                <h2 id="h-faq" class="text-3xl font-semibold tracking-tight">Questions</h2>
                <div class="mt-8 divide-y divide-border rounded-2xl border border-border bg-card">
                    <details v-for="f in faqs" :key="f.q" class="group px-5 py-4">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-medium">
                            {{ f.q }}<span class="text-muted-foreground transition-transform group-open:rotate-45" aria-hidden="true">+</span>
                        </summary>
                        <p class="mt-2 text-sm text-muted-foreground">{{ f.a }}</p>
                    </details>
                </div>
            </div>
        </section>

        <!-- What an account adds -->
        <section class="mx-auto max-w-6xl px-6 py-16" aria-labelledby="h-account">
            <h2 id="h-account" class="max-w-2xl text-3xl font-semibold tracking-tight">Billing clients every month?</h2>
            <p class="mt-3 max-w-2xl text-muted-foreground">
                Create a free account to keep your invoices in one place. Every new account also gets the paid plan free for 30 days, no card needed:
            </p>
            <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="f in accountFeatures" :key="f.title" class="panel">
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-primary/10 text-primary"
                        ><component :is="f.icon" class="h-5 w-5"
                    /></span>
                    <h3 class="mt-4 font-semibold">{{ f.title }}</h3>
                    <p class="mt-1.5 text-sm text-muted-foreground">{{ f.text }}</p>
                </div>
            </div>
            <div class="mt-8 flex flex-wrap items-center gap-3">
                <Link v-if="canRegister" :href="register().url" class="btn-primary btn-lg">Create an account<ArrowRight class="ic" /></Link>
                <Link :href="pricing().url" class="btn-secondary btn-lg">See pricing</Link>
            </div>
        </section>

        <AppFooter class="mx-auto max-w-6xl border-t border-border px-6 py-8" />
    </div>
</template>
