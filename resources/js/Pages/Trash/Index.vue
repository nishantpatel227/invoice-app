<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { FileText, Receipt, RotateCcw, Trash2, Users } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import { formatMoney } from '@/lib/money';
import { formatDateTime, timeAgo } from '@/lib/dates';
import { useCan } from '@/lib/can';
import trashRoutes from '@/routes/trash';

interface TrashRow {
    id: number;
    title: string;
    subtitle: string;
    total?: number;
    currency?: string;
    deleted_at: string;
    days_left: number;
}
interface ForeverTarget {
    ids: number[];
    label: string;
}

const props = withDefaults(
    defineProps<{ invoices: TrashRow[]; estimates?: TrashRow[]; clients: TrashRow[]; expenses?: TrashRow[]; trashDays: number }>(),
    {
        estimates: () => [],
        expenses: () => [],
    },
);
const tabs = [
    { key: 'invoice', label: 'Invoices', plural: 'invoices', one: 'an invoice' },
    { key: 'estimate', label: 'Estimates', plural: 'estimates', one: 'an estimate' },
    { key: 'client', label: 'Clients', plural: 'clients', one: 'a client' },
    { key: 'expense', label: 'Expenses', plural: 'expenses', one: 'an expense' },
];
const listFor = (key: string): TrashRow[] =>
    ({ invoice: props.invoices, estimate: props.estimates, client: props.clients, expense: props.expenses })[key] ?? [];
const can = useCan();

const tab = ref(tabs.find((t) => listFor(t.key).length)?.key ?? 'invoice');
const rows = computed(() => listFor(tab.value));
const current = computed(() => tabs.find((t) => t.key === tab.value)!);
const busy = ref(false);

function restore(ids: number[]) {
    busy.value = true;
    router.post(trashRoutes.restore().url, { type: tab.value, ids }, { preserveScroll: true, onFinish: () => (busy.value = false) });
}

// Deleting for good always asks first
const forever = ref<ForeverTarget | null>(null);
const foreverOpen = computed({ get: () => !!forever.value, set: (v) => !v && (forever.value = null) });
function destroy() {
    busy.value = true;
    router.delete(trashRoutes.destroy().url, {
        data: { type: tab.value, ids: forever.value?.ids },
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
            forever.value = null;
        },
    });
}
const askAll = () => (forever.value = { ids: rows.value.map((r) => r.id), label: `all ${rows.value.length} ${current.value.plural} in the trash` });
</script>

<template>
    <AuthenticatedLayout
        title="Trash"
        :subtitle="`Deleted invoices, estimates, clients and expenses stay here for ${trashDays} days, then they're gone for good.`"
    >
        <template v-if="can.edit && rows.length" #actions>
            <button type="button" class="btn-secondary text-destructive" :disabled="busy" @click="askAll">
                <Trash2 class="ic" />Empty {{ current.plural }}
            </button>
        </template>

        <div class="rise mb-5 inline-flex rounded-xl bg-muted p-1 text-sm" role="tablist" style="--i: 1">
            <button
                v-for="t in tabs"
                :key="t.key"
                type="button"
                role="tab"
                class="flex items-center gap-2 rounded-lg px-3 py-1.5"
                :aria-selected="tab === t.key"
                :class="tab === t.key ? 'bg-card font-medium shadow-sm' : 'text-muted-foreground'"
                @click="tab = t.key"
            >
                {{ t.label }} <span class="text-xs text-muted-foreground">{{ listFor(t.key).length }}</span>
            </button>
        </div>

        <section v-if="rows.length" class="panel rise overflow-hidden p-0" style="--i: 2">
            <ul class="divide-y divide-border">
                <li v-for="r in rows" :key="r.id" class="flex flex-wrap items-center gap-3 px-5 py-3.5">
                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground"
                        ><component :is="tab === 'client' ? Users : tab === 'expense' ? Receipt : FileText" class="ic"
                    /></span>
                    <div class="min-w-40 flex-1">
                        <div class="truncate text-sm font-medium">
                            {{ r.title }}
                            <span v-if="r.total !== undefined" class="num font-normal text-muted-foreground"
                                >· {{ formatMoney(r.total, r.currency) }}</span
                            >
                        </div>
                        <div class="truncate text-xs text-muted-foreground">
                            {{ r.subtitle ? r.subtitle + ' · ' : '' }}deleted
                            <time :datetime="r.deleted_at" :title="formatDateTime(r.deleted_at)">{{ timeAgo(r.deleted_at) }}</time>
                        </div>
                    </div>
                    <span class="text-xs" :class="r.days_left <= 3 ? 'text-(--overdue-fg)' : 'text-muted-foreground'">{{
                        r.days_left === 0 ? 'Goes today' : `${r.days_left} ${r.days_left === 1 ? 'day' : 'days'} left`
                    }}</span>
                    <template v-if="can.edit">
                        <button type="button" class="btn-secondary btn-sm" :disabled="busy" @click="restore([r.id])">
                            <RotateCcw class="ic" />Restore
                        </button>
                        <button
                            type="button"
                            class="btn-icon h-8 w-8 text-muted-foreground hover:text-destructive"
                            :aria-label="`Delete ${r.title} for good`"
                            @click="forever = { ids: [r.id], label: r.title }"
                        >
                            <Trash2 class="ic" />
                        </button>
                    </template>
                </li>
            </ul>
        </section>
        <EmptyState
            v-else
            :icon="Trash2"
            :title="`No deleted ${current.plural}`"
            :description="`When you delete ${current.one}, it waits here for ${trashDays} days in case you change your mind.`"
            class="rise"
            style="--i: 2"
        />

        <ConfirmDialog
            v-model:open="foreverOpen"
            :title="`Delete ${forever?.label} for good?`"
            description="This can't be undone. They won't come back from the trash."
            confirm-label="Delete for good"
            :busy="busy"
            @confirm="destroy"
        />
    </AuthenticatedLayout>
</template>
