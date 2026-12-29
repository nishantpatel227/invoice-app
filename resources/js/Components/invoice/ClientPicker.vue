<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { PopoverRoot, PopoverTrigger, PopoverPortal, PopoverContent } from 'reka-ui';
import { Check, ChevronDown, Lock, Plus, Search } from 'lucide-vue-next';
import { openUpgrade } from '@/lib/plan';
import clientsRoutes from '@/routes/clients';
import type { Client } from '@/types';

const model = defineModel<number | null>({ default: null });
const props = withDefaults(
    defineProps<{ clients: Client[]; locked?: Pick<Client, 'id' | 'name' | 'company_name' | 'email'>[]; invalid?: boolean; canAdd?: boolean }>(),
    {
        locked: () => [],
        canAdd: true,
    },
);

const open = ref(false);
const q = ref('');
const active = ref(0);
const input = ref<HTMLInputElement | null>(null);

const selected = computed(() => props.clients.find((c) => c.id === model.value) ?? null);
const matches = (c: Pick<Client, 'name' | 'company_name' | 'email'>) => {
    const t = q.value.trim().toLowerCase();
    return !t || [c.name, c.company_name, c.email].some((v) => v?.toLowerCase().includes(t));
};
// Under the name: the company when it's called something else, or the email
const under = (c: Pick<Client, 'name' | 'company_name' | 'email'>) => (c.company_name !== c.name && c.company_name) || c.email;
const shown = computed(() => props.clients.filter(matches));
const shownLocked = computed(() => props.locked.filter(matches));

function onOpen(v: boolean) {
    open.value = v;
    if (v) {
        q.value = '';
        active.value = Math.max(
            0,
            shown.value.findIndex((c) => c.id === model.value),
        );
        nextTick(() => input.value?.focus());
    }
}
function choose(c: Client) {
    model.value = c.id;
    open.value = false;
}
// Free plan with no room left: the upgrade prompt opens over the invoice, which stays as it is
function canVisitNew() {
    if (!props.canAdd) unlock();
    return props.canAdd;
}
function unlock() {
    open.value = false;
    openUpgrade('clients');
}
function onKey(e: KeyboardEvent) {
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        active.value = Math.min(active.value + 1, shown.value.length - 1);
    }
    if (e.key === 'ArrowUp') {
        e.preventDefault();
        active.value = Math.max(active.value - 1, 0);
    }
    if (e.key === 'Enter') {
        e.preventDefault();
        if (shown.value[active.value]) choose(shown.value[active.value]);
        else if (shownLocked.value.length) unlock();
    }
}
</script>

<template>
    <PopoverRoot :open="open" @update:open="onOpen">
        <PopoverTrigger
            as="button"
            type="button"
            class="field flex items-center justify-between text-left"
            :class="invalid && 'field-err'"
            aria-haspopup="listbox"
        >
            <span class="truncate" :class="!selected && 'text-muted-foreground'">{{ selected ? selected.name : 'Choose a client' }}</span>
            <ChevronDown class="ic text-muted-foreground" />
        </PopoverTrigger>
        <PopoverPortal>
            <PopoverContent
                align="start"
                :side-offset="8"
                class="pop menu z-modal w-(--reka-popover-trigger-width) p-2 text-foreground"
                style="box-shadow: var(--shadow-lg)"
            >
                <div class="relative mb-2">
                    <Search class="ic absolute top-1/2 left-3 -translate-y-1/2 text-muted-foreground" />
                    <input
                        ref="input"
                        v-model="q"
                        class="field pl-10"
                        placeholder="Search clients"
                        aria-label="Search clients"
                        autocomplete="off"
                        @keydown="onKey"
                        @input="active = 0"
                    />
                </div>
                <ul role="listbox" class="max-h-56 overflow-y-auto">
                    <li
                        v-for="(c, i) in shown"
                        :key="c.id"
                        role="option"
                        :aria-selected="c.id === model"
                        class="flex cursor-pointer items-center gap-3 rounded-md px-3 py-2 text-sm"
                        :class="i === active ? 'bg-muted' : ''"
                        @mousemove="active = i"
                        @click="choose(c)"
                    >
                        <span class="min-w-0 flex-1"
                            ><span class="block truncate font-medium">{{ c.name }}</span
                            ><span v-if="under(c)" class="block truncate text-xs text-muted-foreground">{{ under(c) }}</span></span
                        >
                        <span class="text-xs text-muted-foreground">{{ c.currency || 'CAD' }}</span>
                        <Check v-if="c.id === model" class="ic text-primary" />
                    </li>
                    <li
                        v-for="c in shownLocked"
                        :key="`locked-${c.id}`"
                        role="option"
                        aria-selected="false"
                        :aria-label="`${c.name}, locked on Free`"
                        class="flex cursor-pointer items-center gap-3 rounded-md px-3 py-2 text-sm text-muted-foreground hover:bg-muted"
                        @click="unlock"
                    >
                        <span class="min-w-0 flex-1"
                            ><span class="block truncate font-medium">{{ c.name }}</span
                            ><span v-if="under(c)" class="block truncate text-xs">{{ under(c) }}</span></span
                        >
                        <Lock class="ic" />
                    </li>
                    <li v-if="!shown.length && !shownLocked.length" class="px-3 py-4 text-center text-sm text-muted-foreground">
                        No clients match “{{ q }}”
                    </li>
                </ul>
                <Link
                    :href="clientsRoutes.create({ query: { return: 'invoice' } }).url"
                    class="nav-i mt-1 w-full text-primary"
                    :on-before="canVisitNew"
                    ><Plus class="ic" />New client</Link
                >
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
