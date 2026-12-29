<script setup lang="ts">
import { computed, ref } from 'vue';
import { Deferred, Link } from '@inertiajs/vue3';
import { ArrowLeft, Building2, ExternalLink, History, Receipt } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ActionMenu, { type MenuAction } from '@/Components/admin/ActionMenu.vue';
import AdminActionDialog from '@/Components/admin/AdminActionDialog.vue';
import ChangeList from '@/Components/admin/ChangeList.vue';
import Avatar from '@/Components/ui/Avatar.vue';
import { levels, type AdminActionSpec, type AdminChange, type Level } from '@/lib/admin';
import { addDays, formatDate, toISODate } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { receiptStatus, type PlanReceipt } from '@/lib/plan';
import { plural } from '@/lib/utils';
import usersRoutes from '@/routes/admin/users';

interface Membership {
    interval: string | null;
    renews: string | null;
    cancels: boolean;
    onTrial: boolean;
    active: boolean;
    freeUntil: string | null;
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
        admin: boolean;
        blocked: string | null;
        invoices: number;
        others: number;
        twoFactor: boolean;
        signsInWith: string[];
        joined: string;
        lastActive: string | null;
    };
    businesses: BusinessRow[];
    changes: AdminChange[];
    hasReceipts: boolean;
    receipts?: AdminReceipt[] | null;
}>();

const facts = computed(() => [
    { label: 'Joined', value: formatDate(props.user.joined) },
    { label: 'Last active', value: props.user.lastActive ? formatDate(props.user.lastActive) : 'No recent visit' },
    { label: 'Email', value: props.user.verified ? 'Confirmed' : 'Not confirmed' },
    { label: 'Two-factor sign-in', value: props.user.twoFactor ? 'On' : 'Off' },
    ...(props.user.signsInWith.length ? [{ label: 'Also signs in with', value: props.user.signsInWith.join(', ') }] : []),
]);

function dates(m: Membership) {
    const rows: { label: string; value: string }[] = [];
    if (m.interval) rows.push({ label: 'Pays', value: m.interval === 'year' || m.interval === 'yearly' ? 'Yearly' : 'Monthly' });
    if (m.freeUntil) rows.push({ label: 'Free until', value: formatDate(m.freeUntil) });
    if (m.renews) rows.push({ label: m.cancels ? 'Pro ends' : 'Renews', value: formatDate(m.renews) });
    if (m.trialEnds) rows.push({ label: m.onTrial ? 'Trial ends' : 'Trial ended', value: formatDate(m.trialEnds) });
    rows.push({ label: 'People', value: `${m.people} of ${m.seats}` });
    return rows;
}

const action = ref<AdminActionSpec | null>(null);
const edit = () =>
    (action.value = {
        title: 'Edit user',
        description: 'If the email changes, both addresses are told, and the new one has to be confirmed.',
        confirm: 'Save',
        method: 'put',
        url: usersRoutes.update(props.user.id).url,
        reason: true,
        fields: [
            { name: 'name', label: 'Name', type: 'text', value: props.user.name },
            { name: 'email', label: 'Email', type: 'email', value: props.user.email },
        ],
    });

const support = computed<MenuAction[]>(() => {
    const u = props.user;
    const items: MenuAction[] = [];
    if (!u.blocked) {
        items.push({
            label: 'Send password reset',
            spec: {
                title: 'Send a password reset?',
                description: 'They get an email with a link to choose a new password.',
                confirm: 'Send email',
                method: 'post',
                url: usersRoutes.passwordReset(u.id).url,
            },
        });
        if (!u.verified)
            items.push({
                label: 'Send confirmation email',
                spec: {
                    title: 'Send the confirmation email again?',
                    description: 'They get a new link to confirm their email address.',
                    confirm: 'Send email',
                    method: 'post',
                    url: usersRoutes.verification(u.id).url,
                },
            });
    }
    if (u.admin) return items; // the admin's own account is changed in Profile
    items.push({
        label: 'Sign out everywhere',
        spec: {
            title: 'Sign them out everywhere?',
            description: 'They can sign in again with their password.',
            confirm: 'Sign out',
            method: 'post',
            url: usersRoutes.signOut(u.id).url,
            reason: true,
        },
    });
    if (u.twoFactor)
        items.push({
            label: 'Turn off two-factor',
            spec: {
                title: 'Turn off two-factor sign-in?',
                description:
                    'First make sure it’s really them, for example by asking for something only they know. They’re signed out and told by email.',
                confirm: 'Turn off',
                danger: true,
                method: 'delete',
                url: usersRoutes.twoFactor(u.id).url,
                reason: true,
            },
        });
    items.push(
        u.blocked
            ? {
                  label: 'Unblock',
                  spec: {
                      title: 'Unblock this account?',
                      description: 'They can sign in again, and automatic invoices and reminders start again.',
                      confirm: 'Unblock',
                      method: 'delete',
                      url: usersRoutes.unblock(u.id).url,
                      reason: true,
                  },
              }
            : {
                  label: 'Block',
                  spec: {
                      title: 'Block this account?',
                      description:
                          'They’re signed out and can’t sign in. Automatic invoices and reminders stop. Nothing is deleted, and Pro keeps charging until you cancel it.',
                      confirm: 'Block',
                      danger: true,
                      method: 'post',
                      url: usersRoutes.block(u.id).url,
                      reason: true,
                  },
              },
        {
            label: 'Delete account',
            spec: {
                title: 'Delete this account for good?',
                description: [
                    `This can’t be undone. Everything they made goes with it${u.invoices ? `, including ${plural(u.invoices, 'invoice')}` : ''}.`,
                    u.others ? `${plural(u.others, 'other person', 'other people')} will lose access.` : '',
                    props.businesses.some((b) => b.membership?.active) ? 'Their Pro plan is cancelled first.' : '',
                ]
                    .filter(Boolean)
                    .join(' '),
                confirm: 'Delete for good',
                danger: true,
                method: 'delete',
                url: usersRoutes.destroy(u.id).url,
                reason: true,
                fields: [{ name: 'typed', label: `Type ${u.email} to confirm`, type: 'text' }],
            },
        },
    );
    return items;
});

function changesFor(b: BusinessRow): MenuAction[] {
    const at = { user: props.user.id, team: b.id };
    const m = b.membership;
    if (!m)
        return [
            {
                label: 'Change role',
                spec: {
                    title: 'Change their role',
                    description: `What they can do in ${b.name}.`,
                    confirm: 'Save',
                    method: 'put',
                    url: usersRoutes.role(at).url,
                    reason: true,
                    fields: [{ name: 'role', label: 'Role', type: 'role', value: b.role.toLowerCase() }],
                },
            },
        ];
    if (m.active)
        return [
            m.cancels
                ? {
                      label: 'Resume Pro',
                      spec: {
                          title: 'Resume Pro?',
                          description: `It renews on ${formatDate(m.renews)} and their card is charged.`,
                          confirm: 'Resume',
                          method: 'post',
                          url: usersRoutes.resumePlan(at).url,
                          reason: true,
                      },
                  }
                : {
                      label: 'Cancel Pro',
                      spec: {
                          title: 'Cancel Pro?',
                          description: `They keep it until ${formatDate(m.renews)}, then move to the free plan. For a refund, use Stripe.`,
                          confirm: 'Cancel Pro',
                          danger: true,
                          method: 'post',
                          url: usersRoutes.cancelPlan(at).url,
                          reason: true,
                      },
                  },
        ];
    const gift = b.level === 'gift';
    const items: MenuAction[] = [
        {
            label: gift ? 'Change free Pro’s end date' : 'Give Pro for free',
            spec: {
                title: gift ? 'Change when free Pro ends' : 'Give Pro for free',
                confirm: 'Save',
                method: 'post',
                url: usersRoutes.givePro(at).url,
                reason: true,
                fields: [
                    {
                        name: 'until',
                        label: 'Last day',
                        type: 'date',
                        value: m.freeUntil ?? '',
                        optional: true,
                        hint: 'After this day they move to the free plan. Leave it empty for no end date.',
                    },
                ],
            },
        },
    ];
    if (gift)
        items.push({
            label: 'End free Pro now',
            spec: {
                title: 'End free Pro now?',
                description: 'They move to the free plan. Nothing they made is deleted.',
                confirm: 'End free Pro',
                danger: true,
                method: 'delete',
                url: usersRoutes.takePro(at).url,
                reason: true,
            },
        });
    else
        items.push({
            label: m.onTrial ? 'Extend trial' : 'Start a trial',
            spec: {
                title: m.onTrial ? 'Extend the trial' : 'Start a trial',
                description: m.onTrial ? `It ends on ${formatDate(m.trialEnds)} now.` : 'Every Pro feature, free, no card needed.',
                confirm: 'Save',
                method: 'put',
                url: usersRoutes.trial(at).url,
                reason: true,
                fields: [{ name: 'until', label: 'Last day', type: 'date', value: toISODate(addDays(m.onTrial ? m.trialEnds : null, 14)) }],
            },
        });
    return items;
}
</script>

<template>
    <AdminLayout :title="user.name">
        <Link :href="usersRoutes.index().url" class="btn-ghost btn-sm -ml-3"><ArrowLeft class="ic" />Users</Link>
        <div class="mt-3 mb-6 flex flex-wrap items-center gap-4">
            <Avatar :name="user.name" />
            <div class="min-w-0 max-sm:flex-1">
                <h1 class="text-2xl font-semibold break-words">{{ user.name }}</h1>
                <a :href="`mailto:${user.email}`" class="text-sm break-all text-primary hover:underline">{{ user.email }}</a>
            </div>
            <div class="flex gap-3 max-sm:w-full sm:ml-auto">
                <button v-if="!user.admin" type="button" class="btn-secondary" @click="edit">Edit</button>
                <ActionMenu label="Support" :items="support" @pick="action = $event" />
            </div>
        </div>
        <p v-if="user.blocked" class="mb-6 rounded-lg bg-overdue-bg px-4 py-3 text-sm text-overdue-fg" role="status">
            Blocked since {{ formatDate(user.blocked) }}. They can’t sign in.
        </p>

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
                        <h3 class="min-w-0 break-words">{{ b.name === user.name ? 'Their business' : b.name }}</h3>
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
                    <div class="mt-3 flex flex-wrap items-center gap-4">
                        <ActionMenu label="Change" small :items="changesFor(b)" @pick="action = $event" />
                        <a
                            v-if="b.membership?.stripeUrl"
                            :href="b.membership.stripeUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1 text-primary hover:underline"
                            >Open in Stripe<ExternalLink class="ic-sm"
                        /></a>
                    </div>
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

        <section v-if="changes.length" class="panel mt-6" aria-labelledby="h-changes">
            <h2 id="h-changes" class="ct mb-4"><History aria-hidden="true" />Changes made here</h2>
            <ChangeList :changes="changes" />
        </section>
        <AdminActionDialog v-model="action" />
    </AdminLayout>
</template>
