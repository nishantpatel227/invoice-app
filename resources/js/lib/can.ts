import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/** What the signed-in person may do in the open team: { edit, manageTeam }. Viewers get edit: false. */
export function useCan() {
    const page = usePage();
    return computed(() => page.props.auth?.can ?? { edit: false, manageTeam: false });
}

export const roleLabels: Record<string, string> = { owner: 'Owner', accountant: 'Accountant', viewer: 'Viewer' };
