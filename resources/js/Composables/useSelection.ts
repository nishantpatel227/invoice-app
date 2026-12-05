import { computed, ref, watch } from 'vue';

/** Checkbox selection for a list whose rows change with each page. */
export function useSelection<T extends { id: number }>(rows: () => T[]) {
    const selected = ref(new Set<number>());
    const ids = computed(() => rows().map((r) => r.id));
    watch(ids, (now) => {
        selected.value = new Set([...selected.value].filter((id) => now.includes(id)));
    });
    return {
        selected,
        count: computed(() => selected.value.size),
        all: computed(() => ids.value.length > 0 && ids.value.every((id) => selected.value.has(id))),
        some: computed(() => selected.value.size > 0 && !ids.value.every((id) => selected.value.has(id))),
        toggle(id: number) {
            const next = new Set(selected.value);
            if (next.has(id)) next.delete(id);
            else next.add(id);
            selected.value = next;
        },
        toggleAll() {
            selected.value = ids.value.every((id) => selected.value.has(id)) ? new Set() : new Set(ids.value);
        },
        clear() {
            selected.value = new Set();
        },
    };
}
