<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import LegalLayout from '@/Layouts/LegalLayout.vue';
import { privacy } from '@/routes';

defineProps<{ company: string; contactEmail: string; updated: string }>();
</script>

<template>
    <LegalLayout title="Terms of Service" :updated="updated">
        <p>
            These terms are an agreement between you and {{ company }} for using the InvoFlow service. By creating an account or using the service,
            you agree to them. If you use InvoFlow for a business, you agree on behalf of that business.
        </p>

        <h2>Your account</h2>
        <ul>
            <li>Give accurate details and keep your email address up to date, because we send important account messages there.</li>
            <li>Keep your password safe. You are responsible for what happens in your account and in the teams you own.</li>
            <li>Tell us right away if you think someone else got into your account.</li>
            <li>When you invite people to a team, you decide their role, and you are responsible for what they do there.</li>
        </ul>

        <h2>Your content</h2>
        <p>
            Your invoices, clients and business details stay yours. You give us permission to store, process and send them only to provide InvoFlow to
            you, for example to email an invoice to your client or create a payment link. Our
            <Link :href="privacy().url">Privacy Policy</Link> explains how we handle personal information.
        </p>
        <p>
            You are responsible for your invoices being correct, including amounts, taxes and tax numbers, and for having the right to use your
            clients’ information. InvoFlow calculates totals from what you enter, but it isn’t tax, legal or accounting advice.
        </p>

        <h2>The paid plan</h2>
        <p>
            The free plan has no time limit. Each account can try the paid plan free once, for 30 days, with no card needed; when the trial ends the
            account goes back to the free plan unless you subscribe. The paid plan is billed monthly or yearly, in advance, through Stripe, and renews
            automatically until you cancel. Prices are shown in Canadian dollars, with sales tax added where it applies. We’ll tell you before a price
            changes.
        </p>
        <p>
            You can cancel from Billing at any time. You keep the paid features until the end of the period you’ve paid for, then your team moves to
            the free plan; nothing is deleted. Payments already made aren’t refunded for part of a period, except where the law requires it. If a
            payment fails, we try again for a while; if it still fails, your team moves to the free plan.
        </p>

        <h2>Payments from your clients</h2>
        <p>
            If you connect Stripe, your clients pay you through your own Stripe account, under Stripe’s terms. We don’t hold your money. Refunds,
            disputes and fees are between you, your client and Stripe.
        </p>

        <h2>Acceptable use</h2>
        <p>Don’t use InvoFlow to:</p>
        <ul>
            <li>send fake, misleading or fraudulent invoices, or spam;</li>
            <li>break the law or the rights of others;</li>
            <li>try to get into accounts or data that aren’t yours, or disrupt the service;</li>
            <li>copy, resell or automate the service in ways that put unusual load on it.</li>
        </ul>
        <p>We may limit or suspend an account that breaks these rules. Where we can, we’ll tell you first and give you a chance to fix it.</p>

        <h2>The service</h2>
        <p>
            We work to keep InvoFlow running and your data safe, and we keep backups. We may change, add or remove features. If we remove something
            important or shut down the service, we will give you reasonable notice so you can download your data.
        </p>
        <p>
            InvoFlow is free while it is in early access. If we introduce paid plans, we will tell you the price in advance, and you choose whether to
            subscribe.
        </p>

        <h2>Ending your account</h2>
        <p>
            You can delete your account at any time from your Profile. Download your data first: once deleted, it can’t be recovered. We may close an
            account that seriously or repeatedly breaks these terms.
        </p>

        <h2>Warranty and liability</h2>
        <p>
            InvoFlow is provided “as is”. We don’t promise that it will always be available or free of errors. To the extent the law allows,
            {{ company }} is not liable for indirect or consequential losses, such as lost profits or lost data, and our total liability for any claim
            is limited to the amount you paid us in the 12 months before it. Nothing in these terms limits rights you have under consumer protection
            law that can’t be waived.
        </p>

        <h2>Changes to these terms</h2>
        <p>
            When we change these terms, we update the date at the top. If a change matters, we’ll email you at least 30 days before it takes effect.
            If you keep using InvoFlow after that, the new terms apply.
        </p>

        <h2>Law</h2>
        <p>These terms are governed by the laws of the Province of Ontario and the federal laws of Canada that apply there.</p>

        <h2>Contact</h2>
        <p>
            Questions about these terms: <a :href="`mailto:${contactEmail}`">{{ contactEmail }}</a>.
        </p>
    </LegalLayout>
</template>
