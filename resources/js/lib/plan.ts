// Plans on the front end: the upgrade dialog, trial countdown and pricing maths. The rules live on the server
// (App\Enums\Feature, config/plans.php); this only decides what to show.
import { formatMoney } from '@/lib/money';
import billingRoutes from '@/routes/billing';
import type { Feature } from '@/types';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

/** Start the no-card trial of Pro (owners, once per account: BillingController::trial). */
export const startingTrial = ref(false);
export function startTrial(): void {
    startingTrial.value = true;
    router.post(billingRoutes.trial().url, {}, { preserveScroll: true, onFinish: () => (startingTrial.value = false) });
}

/** The feature the upgrade dialog is open for (null when closed). */
export const upgradeFor = ref<Feature | null>(null);

export function openUpgrade(feature: Feature): void {
    upgradeFor.value = feature;
}

/**
 * Calendar days from today to the day an ISO timestamp falls on, in the viewer's time zone, so the count matches the
 * date shown beside it ("29 days left, ends Jan 11" on Dec 13). 0 on the last day and once it has passed.
 */
export function daysLeft(iso: string | null | undefined, now: Date = new Date()): number {
    if (!iso) return 0;
    const end = new Date(iso);
    if (end.getTime() <= now.getTime()) return 0;
    const day = (d: Date) => Date.UTC(d.getFullYear(), d.getMonth(), d.getDate());
    return Math.round((day(end) - day(now)) / 86400000);
}

/** How much paying yearly saves against twelve monthly payments, as a whole percentage. */
export function yearlySaving(monthly: number, yearly: number): number {
    const full = monthly * 12;
    return full > 0 ? Math.round(((full - yearly) / full) * 100) : 0;
}

/** What Pro costs, saying which dollars ("CA$5.99"): Stripe can show and charge the same price in the buyer's currency. */
export function planPrice(amount: number, currency: string): string {
    const price = formatMoney(amount, currency);
    return currency === 'CAD' ? `CA${price}` : price;
}

/** A plan receipt's status from Stripe (StripeBilling::toReceipt), as a label and badge class. */
export const receiptStatus: Record<string, { label: string; badge: string }> = {
    paid: { label: 'Paid', badge: 'b-paid' },
    refunded: { label: 'Refunded', badge: 'b-draft' },
    part_refunded: { label: 'Partly refunded', badge: 'b-partial' },
    credit: { label: 'Credit', badge: 'b-sent' },
    open: { label: 'Due', badge: 'b-sent' },
    failed: { label: 'Payment failed', badge: 'b-overdue' },
    uncollectible: { label: 'Unpaid', badge: 'b-overdue' },
    void: { label: 'Void', badge: 'b-void' },
};

export interface PlanReceipt {
    id: string;
    number: string | null;
    date: string;
    paidAt: string | null;
    periodStart: string | null;
    periodEnd: string | null;
    interval: 'month' | 'year';
    total: number;
    amountPaid: number;
    refunded: number;
    currency: string;
    status: string;
    lines: { description: string; amount: number }[];
    card?: { brand: string; last4: string } | null;
}
