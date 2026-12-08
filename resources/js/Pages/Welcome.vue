<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, BarChart3, Bell, CreditCard, Eye, FileText, Percent, Repeat, ShieldCheck, Users } from 'lucide-vue-next';
import AppFooter from '@/Components/AppFooter.vue';
import InvoFlowLogo from '@/Components/InvoFlowLogo.vue';
import { dashboard, login, register } from '@/routes';
import { show as guestInvoice } from '@/routes/guest-invoice';

defineProps({ canLogin: Boolean, canRegister: Boolean });
const user = usePage().props.auth.user;

const features = [
    { icon: Eye, title: 'Live preview', text: 'See your invoice take shape as you type.' },
    { icon: Percent, title: 'Canadian taxes built in', text: 'GST, HST, PST and QST on each line, with your tax numbers on every invoice.' },
    { icon: CreditCard, title: 'Get paid online', text: 'Connect Stripe and every invoice gets a Pay now button. Payments mark it paid for you.' },
    { icon: Bell, title: 'Reminders that send themselves', text: 'Polite emails go out when an invoice is overdue, so you don’t have to chase.' },
    { icon: Repeat, title: 'Recurring invoices', text: 'Monthly retainers and subscriptions are created and sent on schedule.' },
    {
        icon: BarChart3,
        title: 'Reports for tax time',
        text: 'Tax collected, who owes what and sales by client, ready to download for your accountant.',
    },
];

const steps = [
    { title: 'Add your business', text: 'Your logo, address and tax numbers go on every invoice.' },
    { title: 'Add your client and line items', text: 'Enter what you charged and apply tax if needed.' },
    { title: 'Download your PDF', text: 'Review the invoice, download it, and share it with your client.' },
];
</script>

<template>
    <Head title="Free Invoice Generator">
        <meta
            head-key="description"
            name="description"
            content="Create and download a free invoice PDF with Canadian taxes. Works on your phone and requires no signup."
        />
    </Head>
    <div class="min-h-dvh bg-background">
        <!-- Hero -->
        <section class="glass-brand relative overflow-hidden">
            <div class="hdr-glow"></div>
            <div class="absolute -right-32 -bottom-32 h-[28rem] w-[28rem] rounded-full bg-white/10 blur-3xl"></div>
            <header class="relative mx-auto flex w-full max-w-6xl items-center justify-between px-4 py-4 sm:px-6 sm:py-6">
                <span class="rounded-xl bg-white px-3 py-2 text-slate-900"><InvoFlowLogo class="h-7 w-auto" /></span>
                <nav v-if="canLogin" class="flex items-center gap-1 sm:gap-2">
                    <Link v-if="user" :href="dashboard().url" class="btn-on-brand">Open dashboard<ArrowRight class="ic" /></Link>
                    <template v-else>
                        <Link
                            :href="login().url"
                            class="inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-medium text-white hover:bg-white/10"
                            >Sign in</Link
                        >
                        <Link
                            v-if="canRegister"
                            :href="register().url"
                            class="hidden min-h-11 items-center rounded-lg px-3 text-sm font-medium text-white hover:bg-white/10 sm:inline-flex"
                            >Create account</Link
                        >
                    </template>
                </nav>
            </header>

            <div
                class="relative mx-auto grid w-full max-w-6xl items-center gap-12 px-4 pt-8 pb-12 sm:px-6 sm:pt-10 sm:pb-20 lg:grid-cols-[1.1fr_1fr] lg:pt-16 lg:pb-28"
            >
                <div>
                    <h1 class="rise text-4xl leading-[1.09] font-semibold tracking-tight sm:text-5xl md:text-6xl" style="--i: 1">
                        Free invoice generator
                    </h1>
                    <p class="rise mt-6 max-w-xl text-lg text-white/85" style="--i: 2">
                        Create a professional invoice on your phone or computer. Add your details, apply Canadian taxes, and download a PDF. No signup
                        required.
                    </p>
                    <div class="rise mt-7 flex flex-col items-start gap-3 sm:flex-row sm:items-center" style="--i: 3">
                        <Link :href="guestInvoice().url" class="btn-on-brand btn-lg w-full sm:w-auto">
                            Create a free invoice<ArrowRight class="ic" aria-hidden="true" />
                        </Link>
                        <Link
                            v-if="user"
                            :href="dashboard().url"
                            class="inline-flex min-h-11 items-center px-3 text-sm font-medium text-white hover:underline"
                            >Open dashboard</Link
                        >
                    </div>
                </div>

                <!-- A sample invoice, drawn in HTML -->
                <div class="rise relative hidden lg:block" style="--i: 3" aria-hidden="true">
                    <div class="rotate-1 rounded-2xl bg-white p-7 text-slate-900 shadow-2xl shadow-blue-950/40">
                        <div class="flex items-start justify-between">
                            <div>
                                <div class="grid h-10 w-10 place-items-center rounded-lg bg-blue-600 text-sm font-semibold text-white">AM</div>
                                <p class="mt-3 text-sm font-semibold">Alex Martin Design</p>
                                <p class="text-xs text-slate-500">Toronto, ON · GST/HST 784512369</p>
                            </div>
                            <div class="text-right">
                                <p class="text-xl font-semibold">Invoice</p>
                                <p class="text-xs text-slate-500">#INV-00042</p>
                                <span class="mt-2 inline-block rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700"
                                    >Paid</span
                                >
                            </div>
                        </div>
                        <div class="mt-6 grid grid-cols-3 gap-3 rounded-xl bg-slate-50 p-4 text-xs">
                            <div>
                                <p class="text-slate-500">Bill to</p>
                                <p class="mt-1 font-medium">Maple &amp; Co.</p>
                            </div>
                            <div>
                                <p class="text-slate-500">Due</p>
                                <p class="mt-1 font-medium">Dec 20, 2026</p>
                            </div>
                            <div class="text-right">
                                <p class="text-slate-500">Amount</p>
                                <p class="mt-1 font-semibold text-blue-700">$2,825.00</p>
                            </div>
                        </div>
                        <table class="mt-5 w-full text-xs">
                            <thead class="text-slate-500">
                                <tr>
                                    <th class="pb-2 text-left font-medium">Item</th>
                                    <th class="pb-2 text-right font-medium">Qty</th>
                                    <th class="pb-2 text-right font-medium">Amount</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr>
                                    <td class="py-2">Brand identity</td>
                                    <td class="py-2 text-right">1</td>
                                    <td class="py-2 text-right">$1,800.00</td>
                                </tr>
                                <tr>
                                    <td class="py-2">Website design</td>
                                    <td class="py-2 text-right">10</td>
                                    <td class="py-2 text-right">$700.00</td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="mt-3 ml-auto w-48 space-y-1 border-t border-slate-100 pt-3 text-xs">
                            <div class="flex justify-between text-slate-500"><span>HST 13%</span><span>$325.00</span></div>
                            <div class="flex justify-between text-sm font-semibold"><span>Total</span><span>$2,825.00</span></div>
                        </div>
                    </div>
                    <div
                        class="absolute -bottom-6 -left-8 flex items-center gap-3 rounded-xl bg-white px-4 py-3 text-sm text-slate-900 shadow-xl shadow-blue-950/30"
                    >
                        <span class="grid h-8 w-8 place-items-center rounded-full bg-emerald-100 text-emerald-700"
                            ><CreditCard class="h-4 w-4"
                        /></span>
                        <span
                            ><span class="block font-medium">Payment received</span
                            ><span class="text-xs text-slate-500">Maple &amp; Co. paid online</span></span
                        >
                    </div>
                </div>
            </div>
        </section>

        <!-- Features -->
        <section class="mx-auto max-w-6xl px-6 py-20" aria-labelledby="h-features">
            <h2 id="h-features" class="max-w-2xl text-3xl font-semibold tracking-tight">Everything you need to bill clients, nothing you don’t</h2>
            <p class="mt-3 max-w-2xl text-muted-foreground">Built for people who’d rather do the work than do the paperwork.</p>
            <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="f in features" :key="f.title" class="panel">
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-primary/10 text-primary"
                        ><component :is="f.icon" class="h-5 w-5"
                    /></span>
                    <h3 class="mt-4 font-semibold">{{ f.title }}</h3>
                    <p class="mt-1.5 text-sm text-muted-foreground">{{ f.text }}</p>
                </div>
            </div>
        </section>

        <!-- How it works -->
        <section class="border-y border-border bg-muted/40" aria-labelledby="h-steps">
            <div class="mx-auto max-w-6xl px-6 py-20">
                <h2 id="h-steps" class="text-3xl font-semibold tracking-tight">Your first invoice in a few minutes</h2>
                <ol class="mt-10 grid gap-8 md:grid-cols-3">
                    <li v-for="(s, i) in steps" :key="s.title">
                        <span class="grid h-9 w-9 place-items-center rounded-full bg-primary text-sm font-semibold text-primary-foreground">{{
                            i + 1
                        }}</span>
                        <h3 class="mt-4 font-semibold">{{ s.title }}</h3>
                        <p class="mt-1.5 text-sm text-muted-foreground">{{ s.text }}</p>
                    </li>
                </ol>
                <div class="mt-12 grid gap-4 sm:grid-cols-3">
                    <div class="flex items-center gap-3 text-sm"><FileText class="h-5 w-5 text-primary" />Invoices and estimates</div>
                    <div class="flex items-center gap-3 text-sm"><Users class="h-5 w-5 text-primary" />A client portal for each client</div>
                    <div class="flex items-center gap-3 text-sm">
                        <ShieldCheck class="h-5 w-5 text-primary" />Teams with owner, accountant and viewer roles
                    </div>
                </div>
            </div>
        </section>

        <!-- Call to action -->
        <section class="mx-auto max-w-6xl px-6 py-20 text-center">
            <h2 class="text-3xl font-semibold tracking-tight">Want to keep an invoice history?</h2>
            <p class="mx-auto mt-3 max-w-xl text-muted-foreground">Create a free account to manage clients and keep future invoices in one place.</p>
            <Link :href="user ? dashboard().url : register().url" class="btn-primary btn-lg mt-8"
                >{{ user ? 'Open dashboard' : 'Create a free account' }}<ArrowRight class="ic"
            /></Link>
        </section>

        <AppFooter class="mx-auto max-w-6xl border-t border-border px-6 py-8" />
    </div>
</template>
