import { reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';

/**
 * Server-side list filters: changes reload the page's props (search is debounced),
 * keeping the URL shareable. Returns the reactive filters and a `loading` flag.
 */
export function useFilters(routeName, initial, { debounce = ['q'] } = {}) {
    const filters = reactive({ ...initial });
    const loading = ref(false);
    let timer;

    const clean = () => Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v !== null && v !== 'all'));
    const reload = () => {
        router.get(route(routeName), clean(), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => (loading.value = true),
            onFinish: () => (loading.value = false),
        });
    };

    Object.keys(initial).forEach((key) => {
        watch(() => filters[key], () => {
            clearTimeout(timer);
            if (debounce.includes(key)) timer = setTimeout(reload, 300);
            else reload();
        });
    });

    function sortBy(column, defaultDir = 'asc') {
        if (filters.sort === column) filters.dir = filters.dir === 'asc' ? 'desc' : 'asc';
        else {
            filters.dir = defaultDir;
            filters.sort = column;
        }
    }

    return { filters, loading, sortBy };
}
