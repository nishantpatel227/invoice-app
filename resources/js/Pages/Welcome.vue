<script setup lang="ts">
// The home page is the free invoice generator: the editor first, then how it works,
// questions and what an account adds. Signed-in users go to their dashboard instead.
import AccountBand from '@/Components/guest/AccountBand.vue';
import GuestInvoiceEditor from '@/Components/guest/GuestInvoiceEditor.vue';
import HowItWorks from '@/Components/guest/HowItWorks.vue';
import PublicFooter from '@/Components/PublicFooter.vue';
import PublicHeader from '@/Components/PublicHeader.vue';
import QuestionList from '@/Components/QuestionList.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import type { TaxCodes } from '@/types';
import { Head } from '@inertiajs/vue3';

defineProps<{ canRegister?: boolean; taxCodes: TaxCodes }>();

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
        q: 'Does it work with GST, HST, PST and QST?',
        a: 'Yes. Choose a ready Canadian rate, such as HST 13% for Ontario or GST 5% + QST 9.975% for Quebec, or type your own. There’s a place for your GST/HST number too.',
    },
    {
        q: 'What should an invoice include?',
        a: 'Your business name and address, your client’s name, an invoice number, the issue and due dates, what you did with its quantity and rate, any tax, and the total. This form has a place for each one.',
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
    <Head title="Free invoice generator" />
    <PublicLayout home>
        <PublicHeader />

        <main class="relative mx-auto max-w-7xl px-4 pb-16 sm:px-8 sm:pb-24">
            <GuestInvoiceEditor :tax-codes="taxCodes">
                <div class="hero-ink pt-6 pb-8 sm:pt-12 lg:pb-14">
                    <h1 class="hero-title rise" style="--i: 1">Free invoice generator</h1>
                    <p class="rise mt-6 text-lg text-pretty sm:mt-8 sm:text-xl" style="--i: 2">
                        Type right on the invoice, then download the PDF. No sign-up, no watermark, and we never keep a copy.
                    </p>
                </div>
            </GuestInvoiceEditor>
        </main>

        <div class="mx-auto grid max-w-7xl gap-16 px-4 sm:gap-24 sm:px-8">
            <HowItWorks />

            <AccountBand :can-register="canRegister" />

            <QuestionList title="Invoice questions" intro="Short answers about the free invoice generator." :items="faqs" />
        </div>

        <PublicFooter />
    </PublicLayout>
</template>
