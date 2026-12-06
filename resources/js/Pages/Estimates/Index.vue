<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { FileSignature, Plus, Search } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useFilters } from '@/Composables/useFilters';
import { formatMoney } from '@/lib/money';
import { formatDate } from '@/lib/dates';
import { plural } from '@/lib/utils';
import { useCan } from '@/lib/can';
import estimatesRoutes from '@/routes/estimates';
import type { Invoice, Paginated } from '@/types';

const can = useCan();
const props = defineProps<{
    estimates: Paginated<Invoice>;
    filters: { q: string; status: string };
    counts: Record<string, number>;
}>();
const { filters, loading } = useFilters(estimatesRoutes.index().url, { q: props.filters.q, status: props.filters.status });

const tabs = [
    { value: 'all', label: 'All' },
    { value: 'draft', label: 'Drafts' },
    { value: 'sent', label: 'Waiting' },
    { value: 'accepted', label: 'Accepted' },
    { value: 'declined', label: 'Declined' },
];
const rows = computed(() => props.estimates.data);
const filtered = computed(() => filters.q || filters.status !== 'all');
</script>

<template>
    <AuthenticatedLayout title="Estimates">
        <template #subtitle
            >{{ plural(counts.all, 'estimate') }}<template v-if="counts.sent"> · {{ counts.sent }} waiting for an answer</template></template
        >
        <template #actions>
            <Link v-if="can.edit" :href="estimatesRoutes.create().url" class="btn-primary"><Plus class="ic" />New estimate</Link>
        </template>

        <EmptyState
            v-if="!counts.all && !filtered"
            :icon="FileSignature"
            title="No estimates yet"
            description="Send a quote first. When the client accepts, turn it into an invoice in one click."
            class="rise"
            style="--i: 1"
        >
            <Link v-if="can.edit" :href="estimatesRoutes.create().url" class="btn-primary"><Plus class="ic" />New estimate</Link>
        </EmptyState>

        <template v-else>
            <div
                class="rise mb-4 flex max-w-full gap-1 overflow-x-auto rounded-xl bg-muted p-1 text-sm md:w-max"
                role="tablist"
                aria-label="Status"
                style="--i: 1"
            >
                <button
                    v-for="t in tabs"
                    :key="t.value"
                    type="button"
                    role="tab"
                    :aria-selected="filters.status === t.value"
                    class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 whitespace-nowrap transition-colors"
                    :class="filters.status === t.value ? 'bg-card font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                    @click="filters.status = t.value"
                >
                    {{ t.label }}<span class="num rounded-full px-1.5 text-xs text-muted-foreground">{{ counts[t.value] }}</span>
                </button>
            </div>

            <section class="panel rise p-0" style="--i: 2">
                <div class="flex flex-wrap items-center gap-3 border-b border-border p-4">
                    <div class="relative min-w-48 flex-1">
                        <Search class="ic absolute top-1/2 left-3 -translate-y-1/2 text-muted-foreground" />
                        <input
                            v-model="filters.q"
                            type="search"
                            class="field pl-9"
                            placeholder="Search number, client or PO"
                            aria-label="Search estimates"
                        />
                    </div>
                </div>

                <div :class="loading && 'opacity-60 transition-opacity'">
                    <div class="hidden overflow-x-auto md:block">
                        <table class="w-full text-sm">
                            <thead class="bg-muted/60 text-left text-xs text-muted-foreground">
                                <tr>
                                    <th class="py-2.5 pr-2 pl-4 font-medium">Estimate</th>
                                    <th class="px-2 py-2.5 font-medium">Client</th>
                                    <th class="px-2 py-2.5 font-medium">Status</th>
                                    <th class="px-2 py-2.5 font-medium">Issued</th>
                                    <th class="px-2 py-2.5 font-medium">Valid until</th>
                                    <th class="py-2.5 pr-4 pl-2 text-right font-medium">Amount</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                <tr v-for="e in rows" :key="e.id" class="transition-colors hover:bg-muted/60">
                                    <td class="py-3 pr-2 pl-4 font-medium">
                                        <Link :href="estimatesRoutes.show(e.id).url" class="hover:text-primary">{{ e.invoice_number }}</Link>
                                    </td>
                                    <td class="max-w-56 truncate px-2 py-3">{{ e.client?.name ?? e.to_name ?? '—' }}</td>
                                    <td class="px-2 py-3"><StatusBadge :status="e.display_status" /></td>
                                    <td class="px-2 py-3 whitespace-nowrap text-muted-foreground">{{ formatDate(e.date) }}</td>
                                    <td
                                        class="px-2 py-3 whitespace-nowrap"
                                        :class="e.display_status === 'expired' ? 'text-(--partial-fg)' : 'text-muted-foreground'"
                                    >
                                        {{ formatDate(e.valid_until) }}
                                    </td>
                                    <td class="num py-3 pr-4 pl-2 text-right font-medium whitespace-nowrap">
                                        {{ formatMoney(e.total, e.currency) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <ul class="divide-y divide-border md:hidden">
                        <li v-for="e in rows" :key="e.id">
                            <Link
                                :href="estimatesRoutes.show(e.id).url"
                                class="flex items-center justify-between gap-3 px-4 py-3 transition-colors hover:bg-muted/60"
                            >
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-medium">{{ e.client?.name ?? e.to_name ?? '—' }}</div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ e.invoice_number }} · valid to {{ formatDate(e.valid_until, { month: 'short', day: 'numeric' }) }}
                                    </div>
                                </div>
                                <div class="grid shrink-0 justify-items-end gap-1">
                                    <span class="num text-sm font-medium">{{ formatMoney(e.total, e.currency) }}</span><StatusBadge
                                        :status="e.display_status"
                                    />
                                </div>
                            </Link>
                        </li>
                    </ul>
                    <div v-if="!rows.length" class="px-6 py-14 text-center">
                        <p class="font-medium">No estimates match</p>
                        <button type="button" class="btn-secondary mt-4" @click="Object.assign(filters, { q: '', status: 'all' })">
                            Clear filters
                        </button>
                    </div>
                </div>
                <Pagination :page="estimates" noun="estimates" />
            </section>
        </template>
    </AuthenticatedLayout>
</template>
