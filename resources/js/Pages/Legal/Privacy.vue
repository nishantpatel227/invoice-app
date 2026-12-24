<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import LegalLayout from '@/Layouts/LegalLayout.vue';
import { terms } from '@/routes';

defineProps<{ company: string; contactEmail: string; updated: string }>();
</script>

<template>
    <LegalLayout title="Privacy Policy" :updated="updated">
        <p>
            InvoLeaf is an invoicing service for freelancers and small businesses<template v-if="company !== 'InvoLeaf'"
                >, run by {{ company }}</template
            >. This policy explains what personal information we collect, why, how long we keep it and how you can see, fix or delete it. We follow
            Canada’s <em>Personal Information Protection and Electronic Documents Act</em> (PIPEDA).
        </p>

        <h2>The short version</h2>
        <ul>
            <li>We collect what we need to run your account and send your invoices. Nothing more.</li>
            <li>We don’t sell your information, show ads or use advertising trackers.</li>
            <li>You can download everything from your Profile, and deleting your account deletes your data.</li>
        </ul>

        <h2>What we collect</h2>
        <h3>About you</h3>
        <ul>
            <li>Your name, email address and password. Passwords are stored only as a one-way hash, so we can’t read them.</li>
            <li>
                Security settings: two-factor sign-in, passkeys, and Google or Microsoft sign-in if you connect one (we get your name and email from
                them).
            </li>
            <li>Sign-in history and devices: the time, IP address and browser of each sign-in, so you can spot sign-ins that weren’t you.</li>
        </ul>
        <h3>About your business</h3>
        <ul>
            <li>What you add in Business settings: business name, address, phone, website, tax numbers, logo and default invoice wording.</li>
            <li>Your Stripe keys, if you connect Stripe. They are encrypted, and used only to create payment links for your invoices.</li>
        </ul>
        <h3>About your clients</h3>
        <p>
            You add your clients’ names, contact details and invoices, and any files you attach to an invoice. We hold and process that information on
            your behalf, only to provide the service to you. You are responsible for having your clients’ permission to use their information this
            way. When a client opens an invoice link, we note that it was viewed, so you can see it on the invoice.
        </p>
        <h3>Cookies and local storage</h3>
        <p>
            We use only the cookies the app needs: one that keeps you signed in, one that protects forms against forgery, and one that recognises your
            device for your sign-in history. Your light or dark mode choice is kept in your browser. Fonts are loaded from Google Fonts, which
            receives your IP address when a page loads.
        </p>

        <h2>Why we use it</h2>
        <ul>
            <li>To run your account and the features you use: invoices, estimates, payments, reminders, reports and teams.</li>
            <li>To send the emails you ask us to send, such as invoices, reminders and receipts, and account emails such as password resets.</li>
            <li>To keep accounts secure and stop abuse.</li>
            <li>To answer you when you contact us, and to meet legal obligations.</li>
        </ul>
        <p>We ask for your consent when you create an account. You can withdraw it at any time by deleting your account.</p>

        <h2>Who we share it with</h2>
        <p>We share information only with service providers that help us run InvoLeaf, and only what they need:</p>
        <ul>
            <li>Hosting and storage, where the app and its database run.</li>
            <li>Email delivery, to send the emails you ask us to send.</li>
            <li>Error monitoring, so we can fix problems. Reports can include the page you were on and your account ID.</li>
            <li>
                Cloudflare Turnstile, which checks that a person, not a bot, is creating an account. It sees your IP address and some browser details
                when you sign up.
            </li>
            <li>Stripe, when your client pays an invoice online. Payments go to your own Stripe account, and we never see card numbers.</li>
            <li>
                Stripe, when you pay for the paid plan. Stripe keeps your card details and billing address; we keep your plan, its renewal date and
                your receipts’ details, never the card number.
            </li>
        </ul>
        <p>
            Some of these providers may store or process information outside Canada, for example in the United States, where it is subject to that
            country’s laws. Each provider is bound by contract to protect it. We may also disclose information when the law requires it.
        </p>

        <h2>How long we keep it</h2>
        <ul>
            <li>Your account, business details, clients and invoices: until you delete them or your account.</li>
            <li>Deleted invoices, estimates and clients: 30 days in the trash, then removed for good, with any files on them.</li>
            <li>Sign-in history: 180 days. Devices: 90 days after they were last used. Team activity history: 1 year.</li>
            <li>Backups: overwritten within 30 days, so deleted information leaves them by then.</li>
        </ul>
        <p>
            Tax rules may require you to keep your own invoices for several years (six years in Canada). Download your data before you delete your
            account.
        </p>

        <h2>Your choices and rights</h2>
        <ul>
            <li><strong>See your information:</strong> use “Download my data” on your Profile to get a copy of everything in one file.</li>
            <li><strong>Correct it:</strong> change your details on your Profile or in Business settings at any time.</li>
            <li>
                <strong>Delete it:</strong> “Delete account” on your Profile removes your account and the teams you own, with their clients and
                invoices.
            </li>
            <li><strong>Ask us:</strong> email us about anything in this policy. We reply within 30 days.</li>
        </ul>
        <p>
            If you’re not happy with our answer, you can complain to the
            <a href="https://www.priv.gc.ca" rel="noopener" target="_blank">Office of the Privacy Commissioner of Canada</a>.
        </p>

        <h2>How we protect it</h2>
        <p>
            All traffic is encrypted (HTTPS). Passwords are hashed, Stripe keys are encrypted, and you can add two-factor sign-in or passkeys.
            Inactive sessions sign out on their own, and team roles limit who can see and change what. If a breach puts you at real risk of
            significant harm, we will tell you and the Privacy Commissioner as the law requires.
        </p>

        <h2>Who can use InvoLeaf</h2>
        <p>
            InvoLeaf is a tool for businesses. It isn’t meant for children, and you must be the age of majority where you live to create an account.
        </p>

        <h2>Changes</h2>
        <p>
            When we change this policy, we update the date at the top. If a change matters, we’ll email you before it takes effect. Please also read
            our <Link :href="terms().url">Terms of Service</Link>.
        </p>

        <h2>Contact</h2>
        <p>
            Our privacy officer answers questions about this policy: <a :href="`mailto:${contactEmail}`">{{ contactEmail }}</a>.
        </p>
    </LegalLayout>
</template>
