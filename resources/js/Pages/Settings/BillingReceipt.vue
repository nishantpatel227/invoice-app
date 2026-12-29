<script setup lang="ts">
// One receipt for InvoLeaf Pro (owners). Built from Stripe's invoice on demand; not one of the team's client invoices.
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { formatDate } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { receiptStatus, type PlanReceipt } from '@/lib/plan';
import billingRoutes from '@/routes/billing';
import { Download } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{ receipt: PlanReceipt; team: string }>();
const status = computed(() => receiptStatus[props.receipt.status] ?? { label: props.receipt.status, badge: 'b-draft' });
const paid = computed(() => ['paid', 'refunded', 'part_refunded'].includes(props.receipt.status));
const credit = computed(() => props.receipt.status === 'credit');
</script>

<template>
    <AuthenticatedLayout
        :title="`${credit ? 'Credit note' : 'Receipt'} ${receipt.number ?? ''}`"
        :crumbs="[{ label: 'Billing', href: billingRoutes.show().url }]"
        subtitle="Your InvoLeaf Pro plan"
    >
        <template #actions>
            <a :href="billingRoutes.receipt.pdf(receipt.id).url" class="btn-secondary" data-test="receipt-pdf"><Download class="ic" />Download PDF</a>
        </template>

        <section class="panel max-w-3xl">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-sm text-muted-foreground">{{ credit ? 'Credit to your account' : paid ? 'Amount paid' : 'Amount due' }}</p>
                    <p class="text-3xl font-semibold tracking-tight">
                        {{ formatMoney(credit ? -receipt.total : paid ? receipt.amountPaid : receipt.total, receipt.currency) }}
                    </p>
                </div>
                <span class="badge" :class="status.badge" data-test="receipt-status">{{ status.label }}</span>
            </div>

            <dl class="mt-6 grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-muted-foreground">Receipt number</dt>
                    <dd class="font-medium">{{ receipt.number ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">{{ receipt.paidAt && !credit ? 'Date paid' : 'Issued' }}</dt>
                    <dd class="font-medium">{{ formatDate((!credit && receipt.paidAt) || receipt.date) }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Plan</dt>
                    <dd class="font-medium">Pro · {{ receipt.interval === 'year' ? 'yearly' : 'monthly' }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Period</dt>
                    <dd class="font-medium">
                        <template v-if="receipt.periodStart">{{ formatDate(receipt.periodStart) }} to {{ formatDate(receipt.periodEnd) }}</template>
                        <template v-else>—</template>
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Billed to</dt>
                    <dd class="font-medium">{{ team }}</dd>
                </div>
                <div v-if="receipt.card && !credit">
                    <dt class="text-muted-foreground">Paid with</dt>
                    <dd class="font-medium">{{ receipt.card.brand }} ending {{ receipt.card.last4 }}</dd>
                </div>
            </dl>

            <ul class="mt-6 text-sm">
                <li v-for="(line, i) in receipt.lines" :key="i" class="flex gap-4 py-3">
                    <span class="flex-1">{{ line.description }}</span>
                    <span class="font-medium tabular-nums">{{ formatMoney(line.amount, receipt.currency) }}</span>
                </li>
                <li class="flex gap-4 py-3 font-semibold">
                    <span class="flex-1">Total ({{ receipt.currency }})</span>
                    <span class="tabular-nums">{{ formatMoney(receipt.total, receipt.currency) }}</span>
                </li>
                <li v-if="receipt.refunded" class="flex gap-4 py-3" data-test="receipt-refunded">
                    <span class="flex-1">Refunded</span>
                    <span class="font-medium tabular-nums">{{ formatMoney(-receipt.refunded, receipt.currency) }}</span>
                </li>
            </ul>
        </section>
    </AuthenticatedLayout>
</template>
