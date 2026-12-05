import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

/** What the signed-in person may do in the open team: { edit, manageTeam }. Viewers get edit: false. */
export function useCan() {
    const page = usePage();
    return computed(() => page.props.auth?.can ?? { edit: false, manageTeam: false });
}

export const roleLabels = { owner: 'Owner', accountant: 'Accountant', viewer: 'Viewer' };
