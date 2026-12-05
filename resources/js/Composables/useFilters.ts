import { router } from '@inertiajs/vue3';
import { reactive, ref, watch } from 'vue';

/**
 * Server-side list filters: changes reload the page's props (search is debounced),
 * keeping the URL shareable. Returns the reactive filters and a `loading` flag.
 */
type FilterValue = string | number | null;

export function useFilters<T extends Record<string, FilterValue>>(url: string, initial: T, { debounce = ['q'] }: { debounce?: string[] } = {}) {
    const filters = reactive({ ...initial }) as T;
    const loading = ref(false);
    let timer: ReturnType<typeof setTimeout> | undefined;

    const clean = () =>
        Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v !== null && v !== 'all')) as Record<string, string | number>;
    const reload = () => {
        router.get(url, clean(), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => (loading.value = true),
            onFinish: () => (loading.value = false),
        });
    };

    Object.keys(initial).forEach((key) => {
        watch(
            () => filters[key as keyof T],
            () => {
                clearTimeout(timer);
                if (debounce.includes(key)) timer = setTimeout(reload, 300);
                else reload();
            },
        );
    });

    function sortBy(column: string, defaultDir: 'asc' | 'desc' = 'asc') {
        const f = filters as Record<string, FilterValue>;
        if (f.sort === column) f.dir = f.dir === 'asc' ? 'desc' : 'asc';
        else {
            f.dir = defaultDir;
            f.sort = column;
        }
    }

    return { filters, loading, sortBy };
}
