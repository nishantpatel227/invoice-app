<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import LegalLayout from '@/Layouts/LegalLayout.vue';
import { privacy } from '@/routes';

defineProps<{ company: string; contactEmail: string; updated: string }>();
</script>

<template>
    <LegalLayout title="Terms of Service" :updated="updated">
        <p>
            InvoLeaf is an invoicing service for freelancers and small businesses<template v-if="company !== 'InvoLeaf'"
                >, operated by {{ company }}</template
            >. These terms cover our invoicing tools, including the free generator and the Pro plan. By creating an account you agree to these terms.
            You must be of legal age and authorized to bind any business you represent. If you simply receive an invoice, viewing or paying it does
            not make you a subscriber or change your agreement with the seller.
        </p>
        <p>
            <strong>Keep independent copies of your records.</strong> InvoLeaf may be interrupted or discontinued. The sections on
            <a href="#closure">service closure</a> and <a href="#liability">limits of liability</a> explain what that means for your business.
        </p>

        <h2>Your account and records</h2>
        <p>
            Keep your contact email current. Protect your credentials, devices and private document links, use two-factor authentication where
            possible, and remove access when someone leaves your team. Report suspected misuse immediately to
            <a :href="`mailto:${contactEmail}`">{{ contactEmail }}</a>. Never email us passwords, secret keys or full card details.
        </p>
        <p>
            You retain your rights in your content. You authorize us and the providers we use to host, process, reproduce and deliver it as needed to
            run and secure the service, follow your instructions and comply with law. We retain our rights in the software and give you a limited,
            non-exclusive right to use it for your business while the service is available and you comply with these terms. See our
            <Link :href="privacy().url">Privacy Policy</Link> for how we handle personal information.
        </p>
        <p>
            You are responsible for lawful collection and sharing of client information, required notices and permissions, and authorized team
            activity. Check recipients, taxes, due dates, amounts and recurring schedules before relying on them. If you ask for a deposit or charge a
            late fee, make sure your client has agreed to it and the law allows it, including fees added automatically. Our calculations and reports
            are tools. We do not provide legal, tax or accounting advice or file returns for you.
        </p>

        <h2>Acceptable use</h2>
        <p>
            Do not send spam, deceptive payment requests or unlawful content, infringe others’ rights, bypass access controls, disrupt the service or
            resell access without permission. Do not put passwords, payment card details, health records or government identity numbers in invoices,
            notes or attachments. Use designated settings for integration credentials and required business tax numbers.
        </p>

        <h2>Subscriptions, renewal and cancellation</h2>
        <p>
            The free plan has no time limit and includes emailing up to 10 invoices a day, 3 saved clients and 1 saved product. Each account can try
            Pro free once, for 30 days, with no card needed. A free plan or trial does not start a paid subscription unless you subscribe. Stripe
            processes subscription payments. Review the price, currency, taxes, billing interval and first charge date at checkout. Monthly and annual
            subscriptions renew automatically in advance until cancelled. A change of billing interval can trigger an immediate prorated charge or
            account credit. We will give advance notice of price increases and obtain agreement where required.
        </p>
        <p>
            Team owners can cancel in Billing before renewal. Normally, access continues through the paid period and the team then moves to the free
            plan. A failed payment may be retried and paid features may be restricted. Moving to the free plan does not delete your records. Voluntary
            cancellation does not usually entitle you to a partial refund, subject to the closure provisions below and applicable law. If Billing is
            inaccessible or a charge continues after cancellation, contact <a :href="`mailto:${contactEmail}`">{{ contactEmail }}</a> promptly with
            the team name and receipt reference.
        </p>

        <h2>Payments from your clients</h2>
        <p>
            You are the seller and receive client payments in your own Stripe account. We do not hold those funds. You handle client disputes,
            refunds, chargebacks, fees and taxes under your agreements and applicable law. A sent status does not prove email delivery. Payment
            updates can be delayed or reversed. Reconcile invoices against Stripe and your bank before releasing goods or issuing refunds.
        </p>

        <h2>Outages, security incidents and suspension</h2>
        <p>
            Maintenance, attacks, data corruption, provider failures or events outside our reasonable control can interrupt service. We may
            temporarily restrict access, disable links or pause automated jobs immediately to contain harm, meet legal obligations or investigate
            misuse. Where safe and lawful, we will explain material restrictions and give you an opportunity to address a breach. We may terminate
            access for serious or repeated violations.
        </p>
        <p>
            We rely on outside companies for hosting, email and payments. We choose them with care, but we do not control their services and cannot
            guarantee their availability or security. We will take reasonable steps to limit disruption and restore affected services where
            practicable. We do not guarantee continuous access, response or recovery times, uninterrupted support, delivery of messages or recovery of
            every record. During an outage, check outstanding payments and scheduled work before resending invoices or collecting money another way.
        </p>

        <h2 id="closure">If we stop operating InvoLeaf</h2>
        <p>
            We may retire features or end the service, including if we can no longer maintain it safely or financially. For a planned closure we will
            aim to give at least 30 days’ advance notice by account email, with an export deadline, billing arrangements and a contact for outstanding
            requests. Where feasible, we will keep exports available during that period. An urgent security threat, legal order, incapacity or sudden
            provider failure may leave less time or make access impossible. In that case we will give notice as soon as reasonably possible, subject
            to law.
        </p>
        <p>
            If we permanently discontinue a paid service before the end of your prepaid term, we will stop its renewals and refund the unused portion
            from the date service ends, subject to applicable law. We will not require a new subscription to request this refund. After closure,
            scheduled invoices, reminders and hosted links may stop working. Arrange another way to bill clients, collect balances and retain records.
            We handle remaining information under our Privacy Policy.
        </p>

        <h2>Exporting records and closing your account</h2>
        <p>
            Regularly use “Download my data” on your Profile. Save PDFs, receipts and uploaded files separately. Do this before deleting an account,
            leaving a team or reaching a closure deadline. Cancel subscriptions in Billing, check the confirmation and revoke integration keys at the
            provider. Deleting your account removes teams you own and cuts off their members’ access. This can be irreversible. It does not cancel
            your separate contracts with clients or third parties.
        </p>

        <h2 id="liability">Warranties and limits of liability</h2>
        <p>
            To the extent permitted by law, we provide InvoLeaf as available and disclaim implied warranties of merchantability, fitness for a
            particular purpose and error-free operation. We take reasonable precautions, but no system is immune to unauthorized access or loss.
        </p>
        <p>
            For business use, to the extent permitted by law, neither party is liable to the other for indirect, incidental, special or consequential
            losses, including indirect losses of profit, revenue, goodwill or data. For claims arising from the service, including ordinary
            negligence, outages, security incidents, data loss or discontinuation, our total liability to you in contract, tort or otherwise is
            limited to the greater of CAD $100 and the subscription fees you paid us for the affected service in the 12 months before the first event
            giving rise to the claim. Client invoice payments are not subscription fees.
        </p>
        <p>
            These exclusions and limits do not apply to fraud, wilful misconduct, gross negligence, refunds owed under these terms or responsibilities
            that cannot legally be excluded or limited. Nothing here waives mandatory privacy, consumer or other statutory protections, prevents
            regulatory complaints or excuses legally required breach notifications.
        </p>

        <h2>Changes and governing law</h2>
        <p>
            We will email account holders at least 30 days before material changes take effect and seek fresh agreement where required. You may stop
            using the service and cancel before a change takes effect. Changes do not rewrite claims that have already arisen. If one provision is
            unenforceable, the others continue to the extent permitted. Obligations concerning accrued payments, refunds, rights in content, privacy
            and liability for earlier events continue as applicable after termination.
        </p>
        <p>
            Alberta law and applicable federal Canadian law govern these terms, subject to mandatory rights and forums available where you live. Send
            questions or disputes to <a :href="`mailto:${contactEmail}`">{{ contactEmail }}</a>. You may also pursue remedies available by law.
        </p>
    </LegalLayout>
</template>
