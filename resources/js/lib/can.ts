import type { Feature } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/** What the signed-in person may do in the open team: { edit, manageTeam }. Viewers get edit: false. */
export function useCan() {
    const page = usePage();
    return computed(() => page.props.auth?.can ?? { edit: false, manageTeam: false });
}

export const roleLabels: Record<string, string> = { owner: 'Owner', accountant: 'Accountant', viewer: 'Viewer' };

/** Whether the open team's plan includes a paid feature (from Team::planSummary on the server). */
export function usePlanFeature(feature: Feature) {
    const page = usePage();
    return computed(() => page.props.auth?.plan?.features[feature] ?? false);
}
