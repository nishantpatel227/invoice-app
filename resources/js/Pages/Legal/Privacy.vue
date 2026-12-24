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
                >, operated by {{ company }}</template
            >. This policy covers visitors, account holders, team members and people who receive documents or pay invoices. Contact our Privacy
            Officer at <a :href="`mailto:${contactEmail}`">{{ contactEmail }}</a> for privacy requests, suspected breaches or questions about
            providers outside Canada. Do not send passwords, Stripe secrets or full card numbers.
        </p>
        <p>
            We handle account, billing and security information for our own operations. When a business uses InvoLeaf to manage client records, we
            process those records on its instructions, subject to our legal duties. Contact the issuing business about invoice details, refunds or
            corrections. We can help route privacy requests. Depending on the activity, Alberta’s Personal Information Protection Act, federal
            Canadian privacy law or other applicable laws may govern.
        </p>

        <h2>What we collect and why</h2>
        <ul>
            <li>
                <strong>Accounts and security.</strong> Names, email addresses, password hashes, sign-in provider identifiers, authentication
                settings, IP addresses, browser details, devices, session information and sign-in events let us authenticate you, detect abuse, notify
                you of unusual access and investigate incidents.
            </li>
            <li>
                <strong>Business records.</strong> Business contacts, logos, tax details, client information, work descriptions, estimates, invoices,
                payment entries, deposits, late fees, expenses, receipt uploads, files attached to invoices, reminders and schedules let us produce
                documents, automate tasks and prepare reports. Team roles and activity records help you manage access and review changes.
            </li>
            <li>
                <strong>Document recipients.</strong> The issuing business supplies contact details and document content. We use them to deliver
                documents, attached files, client statements, payment links, reminders and receipts. Opening a private link can record a view and its
                time, visible to the business. A view does not confirm who opened it. Estimate responses may also be recorded.
            </li>
            <li>
                <strong>Payments.</strong> Stripe handles card entry. We process relevant customer, subscription and payment identifiers, amounts,
                currency, status, dates, billing contacts and limited payment method details for billing, reconciliation and receipts. If a business
                connects Stripe, we store its API key and webhook signing secret encrypted to manage checkout and verify events.
            </li>
            <li>
                <strong>Support.</strong> We use your correspondence, relevant account details and diagnostic logs to answer requests, resolve errors,
                investigate misuse and meet legal obligations. Please share only what we need.
            </li>
        </ul>
        <p>
            We seek consent where required and otherwise collect, use or disclose information only as permitted by law. We do not sell personal
            information or use it for targeted advertising. We will seek new consent before a materially different use where required.
        </p>

        <h2>Cookies, browser storage and guest invoices</h2>
        <p>
            We use cookies for sign-in, device recognition and form security. Your browser may store preferences, unfinished drafts and up to 50 guest
            invoices, including any client details you enter. Generating a guest PDF sends the document and any logo to our server for rendering. This
            does not create a saved account invoice. Importing a guest invoice saves it in your team. On a shared device, remove local copies and
            downloads and clear site data when finished. Signing out or deleting an account may leave browser copies behind.
        </p>

        <h2>Who can see information</h2>
        <p>
            Depending on their permissions, team members can access business records. Anyone with a private document or portal link may be able to
            open it and download the files attached to it. Check recipients and keep links confidential. Email and exported copies can remain with
            recipients even after a link stops working.
        </p>
        <ul>
            <li>Hosting, storage, email delivery and diagnostic providers process relevant data to operate, deliver and troubleshoot the service.</li>
            <li>Stripe processes subscriptions and, for connected businesses, client payments under its own privacy terms.</li>
            <li>
                Google Fonts receives browser requests including IP addresses. Where enabled, Cloudflare Turnstile checks browser and network signals
                for abuse. Google or Microsoft shares account details when you choose its sign-in option.
            </li>
        </ul>
        <p>
            Providers may process information outside Canada, including in the United States, where local laws may permit government access. For a
            copy of our practices covering foreign providers, including the countries, purposes and safeguards involved, contact the Privacy Officer
            at <a :href="`mailto:${contactEmail}`">{{ contactEmail }}</a>.
        </p>
        <p>
            We may disclose information to comply with law, respond to valid legal demands or prevent harm where authorized. In a proposed sale or
            transfer, we may share necessary records under confidentiality and use restrictions where permitted by law. We will provide required
            notices and obtain any necessary consent. Closing the service does not authorize unrestricted sale of records.
        </p>

        <h2>Security and breach response</h2>
        <p>
            Safeguards include password hashing, encrypted Stripe credentials, team permissions and optional two-factor authentication and passkeys.
            We use outside companies for hosting, email and payments. We take reasonable steps to protect your information, but no system is
            completely secure, and we can’t guarantee the security of services we don’t control. This does not remove our own duties under privacy
            law.
        </p>
        <p>
            If you suspect unauthorized access, contact us promptly, secure your email and account, sign out other devices and revoke exposed
            integration keys with the provider.
        </p>
        <p>
            If information is lost, accessed or disclosed without authorization, we will investigate, contain the incident, preserve relevant evidence
            and assess potential harm. We will inform affected business customers promptly where their records are involved, subject to legal
            restrictions, and cooperate with their response. We will keep required records and notify regulators and individuals within applicable
            legal deadlines.
        </p>
        <p>
            Where Alberta’s private-sector law applies and there is a real risk of significant harm, we will report to Alberta’s Commissioner without
            unreasonable delay and follow required individual notification procedures. Where federal PIPEDA applies, we will report qualifying
            breaches to the federal Commissioner and notify affected individuals as soon as feasible. We retain records of all breaches subject to
            that federal requirement for at least 24 months from determination. Notices will describe known risks, protective steps and how to reach
            us.
        </p>

        <h2>Retention, deletion and shutdown</h2>
        <p>
            We keep information while needed for the purposes above. Our scheduled cleanup targets records in trash, with any files attached to them,
            after 30 days, sign-in events after 180 days, inactive device records after 90 days and team activity after one year. These periods do not
            apply to active invoices. Cleanup jobs may run later. You can permanently remove items from trash sooner.
        </p>
        <p>
            Deleting an account removes the account and teams it owns from active use. Records held by other teams, payment providers or recipients
            may remain. We may keep necessary billing, tax, dispute, fraud and incident records for legal or legitimate business needs. Residual
            copies can remain in restricted backups until those backups are deleted. Once retention is no longer necessary, we will securely destroy
            or anonymize the information.
        </p>
        <p>
            If InvoLeaf closes, we will limit processing to winding down the service, exports, security, refunds and remaining legal duties. We will
            apply the same safeguards and retention rules to remaining records. See the
            <Link :href="terms().url">Terms of Service</Link> for notice, exports and prepaid subscriptions.
        </p>

        <h2>Your choices and complaints</h2>
        <p>
            “Download my data” on your Profile provides a JSON file of account information and records from teams you own. It lists attached files but
            does not include the files themselves, PDFs or credentials. Save those separately. “Delete account” affects everyone on teams you own.
        </p>
        <p>
            Contact our Privacy Officer at <a :href="`mailto:${contactEmail}`">{{ contactEmail }}</a> to request access, correction, deletion, details
            about use or disclosure, withdrawal of consent, or a review of a concern. We may need to verify your identity or authority. Withdrawal is
            subject to legal and contractual limits and may prevent certain features from working. We will respond within the applicable legal period
            and explain any permitted refusal or extension.
        </p>
        <p>
            You may contact the <a href="https://oipc.ab.ca/">Office of the Information and Privacy Commissioner of Alberta</a> or the
            <a href="https://www.priv.gc.ca/">Office of the Privacy Commissioner of Canada</a>, depending on your concern.
        </p>
        <h2>Changes</h2>
        <p>
            We will update the date above when this policy changes and notify account holders by email before material changes take effect. We will
            obtain additional consent where required.
        </p>
    </LegalLayout>
</template>
