// Plans on the front end: the upgrade dialog, trial countdown and pricing maths. The rules live on the server
// (App\Enums\Feature, config/plans.php); this only decides what to show.
import type { Feature } from '@/types';
import { ref } from 'vue';

/** The feature the upgrade dialog is open for (null when closed). */
export const upgradeFor = ref<Feature | null>(null);

export function openUpgrade(feature: Feature): void {
    upgradeFor.value = feature;
}

/** Whole days left until an ISO timestamp, rounded up: 1 on the last day, 0 once it has passed. */
export function daysLeft(iso: string | null | undefined, now: Date = new Date()): number {
    if (!iso) return 0;
    const ms = new Date(iso).getTime() - now.getTime();
    return ms <= 0 ? 0 : Math.ceil(ms / 86400000);
}

/** How much paying yearly saves against twelve monthly payments, as a whole percentage. */
export function yearlySaving(monthly: number, yearly: number): number {
    const full = monthly * 12;
    return full > 0 ? Math.round(((full - yearly) / full) * 100) : 0;
}
