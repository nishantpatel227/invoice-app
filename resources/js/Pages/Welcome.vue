<script setup lang="ts">
// The home page is the free invoice generator: the editor first, then how it works,
// questions and what an account adds. Signed-in users go to their dashboard instead.
import AppFooter from '@/Components/AppFooter.vue';
import AccountBand from '@/Components/guest/AccountBand.vue';
import GuestInvoiceEditor from '@/Components/guest/GuestInvoiceEditor.vue';
import HowItWorks from '@/Components/guest/HowItWorks.vue';
import ThemeSwitch from '@/Components/ui/ThemeSwitch.vue';
import InvoLeafLogo from '@/Components/InvoLeafLogo.vue';
import { login, pricing } from '@/routes';
import type { TaxCodes } from '@/types';
import '@fontsource-variable/mona-sans/wdth.css';
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';

defineProps<{ canRegister?: boolean; taxCodes: TaxCodes }>();

// The buttons' second colour spreads from where the pointer comes in or presses
function aimButton(event: PointerEvent) {
    const button = (event.target as HTMLElement).closest<HTMLElement>('.btn-duo');
    if (!button || button.contains(event.relatedTarget as Node | null)) return;
    const box = button.getBoundingClientRect();
    button.style.setProperty('--x', `${event.clientX - box.left}px`);
    button.style.setProperty('--y', `${event.clientY - box.top}px`);
}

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
</script>

<template>
    <Head title="Free Invoice Generator" />
    <div class="app-bg home relative min-h-dvh overflow-x-clip" @pointerover="aimButton" @pointerout="aimButton" @pointerdown="aimButton">
        <!-- One large leaf, the shape from the logo -->
        <div class="hero-field" aria-hidden="true"></div>
        <header class="hero-ink relative z-10 mx-auto flex w-full max-w-7xl items-center justify-between px-5 py-3 sm:px-8 sm:py-5">
            <Link href="/" class="shrink-0" aria-label="InvoLeaf home"><InvoLeafLogo class="logo-draw h-7 w-auto" /></Link>
            <nav class="flex items-center gap-1 text-[15px] font-medium sm:gap-3" aria-label="Account">
                <Link :href="pricing().url" class="inline-flex min-h-11 items-center px-3 underline-offset-4 hover:underline">Pricing</Link>
                <Link :href="login().url" class="btn-duo h-10! text-[15px]!">Sign in</Link>
            </nav>
        </header>

        <main class="relative mx-auto max-w-7xl px-3 pb-20 sm:px-8">
            <GuestInvoiceEditor :tax-codes="taxCodes">
                <div class="hero-ink px-2 pt-6 pb-8 sm:px-0 sm:pt-12 lg:pb-14">
                    <h1 class="hero-title rise" style="--i: 1">Free invoice generator</h1>
                    <p class="rise mt-5 text-lg leading-snug text-pretty sm:mt-7 sm:text-[22px]" style="--i: 2">
                        Type right on the invoice, then download the PDF. No sign-up, no watermark, and we never keep a copy.
                    </p>
                </div>
            </GuestInvoiceEditor>
        </main>

        <div class="mx-auto grid max-w-7xl gap-20 px-4 pb-20 sm:gap-28 sm:px-8 sm:pb-28">
            <HowItWorks />

            <AccountBand :can-register="canRegister" />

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
