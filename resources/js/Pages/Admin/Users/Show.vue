<script setup lang="ts">
import { Deferred, Link } from '@inertiajs/vue3';
import { ArrowLeft, Building2, ExternalLink, Receipt } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Avatar from '@/Components/ui/Avatar.vue';
import { levels, type Level } from '@/lib/admin';
import { formatDate } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { receiptStatus, type PlanReceipt } from '@/lib/plan';
import usersRoutes from '@/routes/admin/users';

interface Membership {
    interval: string | null;
    renews: string | null;
    cancels: boolean;
    onTrial: boolean;
    trialEnds: string | null;
    people: number;
    seats: number;
    paymentFailed: string | null;
    stripeUrl: string | null;
}
interface BusinessRow {
    id: number;
    name: string;
    role: string;
    can: string;
    owner: { id: number; name: string } | null;
    hasSeat: boolean;
    level: Level;
    membership: Membership | null;
}
type AdminReceipt = Pick<PlanReceipt, 'id' | 'number' | 'date' | 'paidAt' | 'total' | 'currency' | 'status'> & { business: string; url: string };

const props = defineProps<{
    user: {
        id: number;
        name: string;
        email: string;
        verified: boolean;
        twoFactor: boolean;
        signsInWith: string[];
        joined: string;
        lastActive: string | null;
    };
    businesses: BusinessRow[];
    hasReceipts: boolean;
    receipts?: AdminReceipt[] | null;
}>();

const facts = [
    { label: 'Joined', value: formatDate(props.user.joined) },
    { label: 'Last active', value: props.user.lastActive ? formatDate(props.user.lastActive) : 'No recent visit' },
    { label: 'Email', value: props.user.verified ? 'Confirmed' : 'Not confirmed' },
    { label: 'Two-factor sign-in', value: props.user.twoFactor ? 'On' : 'Off' },
    ...(props.user.signsInWith.length ? [{ label: 'Also signs in with', value: props.user.signsInWith.join(', ') }] : []),
];

function dates(m: Membership) {
    const rows: { label: string; value: string }[] = [];
    if (m.interval) rows.push({ label: 'Pays', value: m.interval === 'year' || m.interval === 'yearly' ? 'Yearly' : 'Monthly' });
    if (m.renews) rows.push({ label: m.cancels ? 'Pro ends' : 'Renews', value: formatDate(m.renews) });
    if (m.trialEnds) rows.push({ label: m.onTrial ? 'Trial ends' : 'Trial ended', value: formatDate(m.trialEnds) });
    rows.push({ label: 'People', value: `${m.people} of ${m.seats}` });
    return rows;
}
</script>

<template>
    <AdminLayout :title="user.name">
        <Link :href="usersRoutes.index().url" class="btn-ghost btn-sm -ml-3"><ArrowLeft class="ic" />Users</Link>
        <div class="mt-3 mb-6 flex items-center gap-4">
            <Avatar :name="user.name" />
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold break-words">{{ user.name }}</h1>
                <a :href="`mailto:${user.email}`" class="text-sm break-all text-primary hover:underline">{{ user.email }}</a>
            </div>
        </div>

        <section class="panel mb-6" aria-label="Account">
            <dl class="flex flex-wrap gap-x-10 gap-y-4 text-sm">
                <div v-for="f in facts" :key="f.label">
                    <dt class="text-xs text-muted-foreground">{{ f.label }}</dt>
                    <dd class="mt-1 font-medium">{{ f.value }}</dd>
                </div>
            </dl>
        </section>

        <section class="panel" aria-labelledby="h-businesses">
            <h2 id="h-businesses" class="ct mb-4"><Building2 aria-hidden="true" />Membership and permissions</h2>
            <ul class="divide-y divide-border text-sm">
                <li v-for="b in businesses" :key="b.id" class="py-4 first:pt-0 last:pb-0" data-test="business">
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="min-w-0 break-words">{{ b.name }}</h3>
                        <span class="badge shrink-0" :class="levels[b.level].badge">{{ levels[b.level].label }}</span>
                    </div>
                    <p v-if="b.membership?.paymentFailed" class="mt-1 text-overdue-fg">
                        Payment failed on {{ formatDate(b.membership.paymentFailed) }}
                    </p>
                    <p class="mt-1 text-muted-foreground">
                        <span class="font-medium text-foreground">{{ b.role }}.</span> {{ b.can }}
                        <template v-if="b.owner"
                            >Owned by
                            <Link :href="usersRoutes.show(b.owner.id).url" class="text-primary hover:underline">{{ b.owner.name }}</Link>.</template
                        >
                    </p>
                    <p v-if="!b.hasSeat" class="mt-1 text-overdue-fg">Can’t open it now: the plan has no seat left for them.</p>
                    <dl v-if="b.membership" class="mt-3 flex flex-wrap gap-x-8 gap-y-3">
                        <div v-for="d in dates(b.membership)" :key="d.label">
                            <dt class="text-xs text-muted-foreground">{{ d.label }}</dt>
                            <dd class="mt-1">{{ d.value }}</dd>
                        </div>
                    </dl>
                    <a
                        v-if="b.membership?.stripeUrl"
                        :href="b.membership.stripeUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="mt-3 inline-flex items-center gap-1 text-primary hover:underline"
                        >Open in Stripe<ExternalLink class="ic-sm"
                    /></a>
                </li>
            </ul>
        </section>

        <section class="panel mt-6" aria-labelledby="h-receipts">
            <h2 id="h-receipts" class="ct mb-4"><Receipt aria-hidden="true" />Receipts</h2>
            <p v-if="!hasReceipts" class="text-sm text-muted-foreground">Hasn’t paid for InvoLeaf yet.</p>
            <Deferred v-else data="receipts">
                <template #fallback><span class="skel block h-5 w-full"></span></template>
                <p v-if="receipts === null" class="text-sm text-muted-foreground">Stripe didn’t answer. Please try again in a minute.</p>
                <p v-else-if="!receipts?.length" class="text-sm text-muted-foreground">No receipts yet.</p>
                <ul v-else class="divide-y divide-border">
                    <li v-for="r in receipts" :key="r.id" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3 text-sm" data-test="receipt">
                        <span class="w-28 text-muted-foreground">{{ formatDate(r.paidAt ?? r.date) }}</span>
                        <a
                            :href="r.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="min-w-0 truncate font-medium text-primary hover:underline"
                            >{{ r.number ?? 'Open in Stripe' }}</a
                        >
                        <span v-if="businesses.filter((b) => b.membership).length > 1" class="min-w-0 truncate text-muted-foreground">{{
                            r.business
                        }}</span>
                        <span class="num ml-auto font-medium"
                            >{{ formatMoney(Math.abs(r.total), r.currency) }}{{ r.total < 0 ? ' credit' : '' }}</span
                        >
                        <span class="badge" :class="receiptStatus[r.status]?.badge ?? 'b-draft'">{{
                            receiptStatus[r.status]?.label ?? r.status
                        }}</span>
                    </li>
                </ul>
            </Deferred>
        </section>
    </AdminLayout>
</template>
