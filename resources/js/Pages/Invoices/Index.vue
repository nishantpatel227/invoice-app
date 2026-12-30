<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { DropdownMenuRoot, DropdownMenuTrigger, DropdownMenuPortal, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator } from 'reka-ui';
import { CircleCheck, Copy, Download, Ellipsis, Eye, FileText, Pencil, Plus, Search, Send, Trash2, X } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import SortHeader from '@/Components/ui/SortHeader.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import SelectField from '@/Components/ui/SelectField.vue';
import { useFilters } from '@/Composables/useFilters';
import { useSelection } from '@/Composables/useSelection';
import { formatMoney } from '@/lib/money';
import { formatDate } from '@/lib/dates';
import { plural } from '@/lib/utils';
import { useCan } from '@/lib/can';
import invoicesRoutes from '@/routes/invoices';
import type { Client, Invoice, InvoiceStatus, Paginated } from '@/types';

const can = useCan();
const props = defineProps<{
    invoices: Paginated<Invoice>;
    filters: { q: string; status: string; client: number | null; period: string; from: string; to: string; sort: string; dir: 'asc' | 'desc' };
    counts: Record<string, number>;
    clients: Pick<Client, 'id' | 'name'>[];
}>();

const { filters, loading, sortBy } = useFilters(invoicesRoutes.index().url, {
    q: props.filters.q,
    status: props.filters.status,
    client: props.filters.client ?? '',
    period: props.filters.period,
    from: props.filters.from,
    to: props.filters.to,
    sort: props.filters.sort,
    dir: props.filters.dir,
});

const periods = [
    { value: '', label: 'Any date' },
    { value: 'month', label: 'This month' },
    { value: 'last_month', label: 'Last month' },
    { value: 'q', label: 'Last 3 months' },
    { value: 'year', label: 'This year' },
    { value: 'last_year', label: 'Last year' },
    { value: 'custom', label: 'Custom dates' },
];
watch(
    () => filters.period,
    (period) => {
        if (period !== 'custom') Object.assign(filters, { from: '', to: '' });
    },
);

const tabs = [
    { value: 'all', label: 'All' },
    { value: 'draft', label: 'Drafts' },
    { value: 'unpaid', label: 'Unpaid' },
    { value: 'sent', label: 'Not due yet' },
    { value: 'partial', label: 'Partly paid' },
    { value: 'overdue', label: 'Overdue' },
    { value: 'paid', label: 'Paid' },
];

const rows = computed(() => props.invoices.data);
const sel = useSelection(() => rows.value);
const filtered = computed(() => filters.q || filters.status !== 'all' || filters.client || filters.period);

const busy = ref(false);
const confirm = ref<{ open: boolean; ids: number[]; label: string }>({ open: false, ids: [], label: '' });
function bulk(action: 'sent' | 'paid' | 'delete', ids: number[] = [...sel.selected.value]) {
    busy.value = true;
    router.post(
        invoicesRoutes.bulk().url,
        { action, ids },
        {
            preserveScroll: true,
            onSuccess: () => sel.clear(),
            onFinish: () => {
                busy.value = false;
                confirm.value.open = false;
            },
        },
    );
}
function askDelete(ids: number[], label: string) {
    confirm.value = { open: true, ids, label };
}
function setStatus(inv: Invoice, status: InvoiceStatus) {
    router.put(invoicesRoutes.updateStatus(inv.id).url, { status }, { preserveScroll: true });
}
function clearFilters() {
    Object.assign(filters, { q: '', status: 'all', client: '', period: '', from: '', to: '' });
}
</script>

<template>
    <AuthenticatedLayout title="Invoices">
        <template #subtitle
            >{{ plural(counts.all, 'invoice')
            }}<template v-if="counts.overdue">
                · <span class="text-overdue-fg">{{ counts.overdue }} overdue</span></template
            ></template
        >
        <template #actions>
            <Link v-if="can.edit && (counts.all || filtered)" :href="invoicesRoutes.create().url" class="btn-primary md:hidden"
                ><Plus class="ic" />New invoice</Link
            >
        </template>

        <EmptyState
            v-if="!counts.all && !filtered"
            :icon="FileText"
            title="No invoices yet"
            description="Start with New invoice. It’s saved as a draft until you mark it sent."
            class="rise"
            style="--i: 1"
        >
            <Link v-if="can.edit" :href="invoicesRoutes.create().url" class="btn-primary"><Plus class="ic" />New invoice</Link>
        </EmptyState>

        <template v-else>
            <!-- Status tabs -->
            <div class="rise seg mb-4 md:w-max" role="tablist" aria-label="Status" style="--i: 1">
                <button
                    v-for="t in tabs"
                    :key="t.value"
                    type="button"
                    role="tab"
                    :aria-selected="filters.status === t.value"
                    class="flex items-center gap-2"
                    :class="{ on: filters.status === t.value }"
                    @click="filters.status = t.value"
                >
                    {{ t.label
                    }}<span
                        class="num rounded-sm px-2 text-xs"
                        :class="t.value === 'overdue' && counts.overdue ? 'bg-overdue-bg text-overdue-fg' : ''"
                        >{{ counts[t.value] }}</span
                    >
                </button>
            </div>

            <section class="panel rise p-0" style="--i: 2">
                <!-- Toolbar / bulk bar -->
                <div
                    v-if="sel.count.value"
                    class="flex flex-wrap items-center gap-2 rounded-t-lg bg-primary-soft px-4 py-3 text-sm text-primary-soft-foreground"
                >
                    <b class="mr-2 font-medium">{{ sel.count.value }} selected</b>
                    <button type="button" class="btn-secondary btn-sm" :disabled="busy" @click="bulk('sent')"><Send class="ic" />Mark sent</button>
                    <button type="button" class="btn-secondary btn-sm" :disabled="busy" @click="bulk('paid')">
                        <CircleCheck class="ic" />Mark paid
                    </button>
                    <button
                        type="button"
                        class="btn-secondary btn-sm text-destructive"
                        :disabled="busy"
                        @click="askDelete([...sel.selected.value], plural(sel.count.value, 'invoice'))"
                    >
                        <Trash2 class="ic" />Delete
                    </button>
                    <button type="button" class="btn-icon ml-auto h-8 w-8" aria-label="Clear selection" @click="sel.clear()"><X class="ic" /></button>
                </div>
                <div v-else class="flex flex-wrap items-center gap-3 p-4">
                    <div class="relative min-w-48 flex-1 max-sm:basis-full">
                        <Search class="ic absolute top-1/2 left-3 -translate-y-1/2 text-muted-foreground" />
                        <input
                            v-model="filters.q"
                            type="search"
                            class="field pl-10"
                            placeholder="Search number, client or PO"
                            aria-label="Search invoices"
                        />
                    </div>
                    <SelectField v-model="filters.client" class="min-w-0 max-sm:flex-1 sm:w-56" aria-label="Client">
                        <option value="">All clients</option>
                        <option v-for="c in clients" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </SelectField>
                    <SelectField v-model="filters.period" class="min-w-0 max-sm:flex-1 sm:w-44" aria-label="Issued">
                        <option v-for="p in periods" :key="p.value" :value="p.value">{{ p.label }}</option>
                    </SelectField>
                    <div v-if="filters.period === 'custom'" class="flex min-w-0 items-center gap-2 text-sm max-sm:w-full">
                        <input
                            v-model="filters.from"
                            type="date"
                            class="field min-w-0 max-sm:flex-1 max-sm:basis-0 max-sm:px-3"
                            aria-label="From"
                            :max="filters.to || undefined"
                        />
                        <span class="text-muted-foreground">to</span>
                        <input
                            v-model="filters.to"
                            type="date"
                            class="field min-w-0 max-sm:flex-1 max-sm:basis-0 max-sm:px-3"
                            aria-label="To"
                            :min="filters.from || undefined"
                        />
                    </div>
                    <button v-if="filtered" type="button" class="btn-ghost btn-sm" @click="clearFilters">Clear</button>
                </div>

                <div :class="loading && 'opacity-60 transition-opacity'">
                    <!-- Desktop table -->
                    <div class="relative hidden overflow-x-auto md:block">
                        <table class="w-full text-sm">
                            <thead class="bg-muted/60 text-left text-xs text-muted-foreground">
                                <tr>
                                    <th v-if="can.edit" class="w-10 py-3 pl-4">
                                        <input
                                            type="checkbox"
                                            class="check"
                                            :checked="sel.all.value"
                                            :indeterminate="sel.some.value"
                                            aria-label="Select all on this page"
                                            @change="sel.toggleAll()"
                                        />
                                    </th>
                                    <th class="px-2 py-3">
                                        <SortHeader column="number" :sort="filters.sort" :dir="filters.dir" @sort="sortBy($event, 'desc')"
                                            >Invoice</SortHeader
                                        >
                                    </th>
                                    <th class="px-2 py-3 font-medium">Client</th>
                                    <th class="px-2 py-3 font-medium">Status</th>
                                    <th class="px-2 py-3">
                                        <SortHeader column="date" :sort="filters.sort" :dir="filters.dir" @sort="sortBy($event, 'desc')"
                                            >Issued</SortHeader
                                        >
                                    </th>
                                    <th class="px-2 py-3">
                                        <SortHeader column="due" :sort="filters.sort" :dir="filters.dir" @sort="sortBy($event)">Due</SortHeader>
                                    </th>
                                    <th class="px-2 py-3 text-right">
                                        <SortHeader
                                            column="total"
                                            :sort="filters.sort"
                                            :dir="filters.dir"
                                            align="right"
                                            @sort="sortBy($event, 'desc')"
                                            >Amount</SortHeader
                                        >
                                    </th>
                                    <th class="w-12 py-3 pr-4"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                <tr
                                    v-for="inv in rows"
                                    :key="inv.id"
                                    class="group transition-colors hover:bg-muted/60"
                                    :class="sel.selected.value.has(inv.id) && 'bg-primary-soft/50'"
                                >
                                    <td v-if="can.edit" class="py-3 pl-4">
                                        <input
                                            type="checkbox"
                                            class="check"
                                            :checked="sel.selected.value.has(inv.id)"
                                            :aria-label="`Select ${inv.invoice_number}`"
                                            @change="sel.toggle(inv.id)"
                                        />
                                    </td>
                                    <td class="px-2 py-3 font-medium">
                                        <Link :href="invoicesRoutes.show(inv.id).url" class="hover:text-primary">{{ inv.invoice_number }}</Link>
                                    </td>
                                    <td class="max-w-56 truncate px-2 py-3">{{ inv.client?.name ?? inv.to_name ?? '—' }}</td>
                                    <td class="px-2 py-3"><StatusBadge :status="inv.display_status" /></td>
                                    <td class="px-2 py-3 whitespace-nowrap text-muted-foreground">{{ formatDate(inv.date) }}</td>
                                    <td
                                        class="px-2 py-3 whitespace-nowrap"
                                        :class="inv.display_status === 'overdue' ? 'text-overdue-fg' : 'text-muted-foreground'"
                                    >
                                        {{ formatDate(inv.due_date) }}
                                    </td>
                                    <td class="num px-2 py-3 text-right font-medium whitespace-nowrap">
                                        {{ formatMoney(inv.total, inv.currency)
                                        }}<span
                                            v-if="inv.status === 'sent' && inv.amount_paid > 0"
                                            class="block text-xs font-normal text-muted-foreground"
                                            >{{ formatMoney(inv.balance, inv.currency) }} left</span
                                        >
                                    </td>
                                    <td class="py-3 pr-4 text-right">
                                        <DropdownMenuRoot>
                                            <DropdownMenuTrigger class="btn-icon h-8 w-8" :aria-label="`Actions for ${inv.invoice_number}`"
                                                ><Ellipsis class="ic"
                                            /></DropdownMenuTrigger>
                                            <DropdownMenuPortal>
                                                <DropdownMenuContent align="end" :side-offset="4" class="menu pop w-48">
                                                    <DropdownMenuItem as-child
                                                        ><Link :href="invoicesRoutes.show(inv.id).url" class="menu-i"
                                                            ><Eye class="ic text-muted-foreground" />View</Link
                                                        ></DropdownMenuItem
                                                    >
                                                    <DropdownMenuItem v-if="can.edit" as-child
                                                        ><Link :href="invoicesRoutes.edit(inv.id).url" class="menu-i"
                                                            ><Pencil class="ic text-muted-foreground" />Edit</Link
                                                        ></DropdownMenuItem
                                                    >
                                                    <DropdownMenuItem as-child
                                                        ><a :href="invoicesRoutes.download(inv.id).url" target="_blank" class="menu-i"
                                                            ><Download class="ic text-muted-foreground" />Download PDF</a
                                                        ></DropdownMenuItem
                                                    >
                                                    <template v-if="can.edit">
                                                        <DropdownMenuSeparator class="my-1 h-px bg-border" />
                                                        <DropdownMenuItem
                                                            v-if="inv.status === 'draft'"
                                                            class="menu-i"
                                                            @select="setStatus(inv, 'sent')"
                                                            ><Send class="ic text-muted-foreground" />Mark sent</DropdownMenuItem
                                                        >
                                                        <DropdownMenuItem v-if="inv.status === 'sent'" class="menu-i" @select="setStatus(inv, 'paid')"
                                                            ><CircleCheck class="ic text-muted-foreground" />Mark paid in full</DropdownMenuItem
                                                        >
                                                        <DropdownMenuItem class="menu-i" @select="router.post(invoicesRoutes.duplicate(inv.id).url)"
                                                            ><Copy class="ic text-muted-foreground" />Duplicate</DropdownMenuItem
                                                        >
                                                        <DropdownMenuItem
                                                            class="menu-i text-destructive"
                                                            @select="askDelete([inv.id], inv.invoice_number)"
                                                            ><Trash2 class="ic" />Delete</DropdownMenuItem
                                                        >
                                                    </template>
                                                </DropdownMenuContent>
                                            </DropdownMenuPortal>
                                        </DropdownMenuRoot>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Phone list -->
                    <ul class="md:hidden">
                        <li v-for="inv in rows" :key="inv.id">
                            <Link
                                :href="invoicesRoutes.show(inv.id).url"
                                class="flex items-center justify-between gap-3 px-4 py-3 transition-colors hover:bg-muted/60"
                            >
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-medium">{{ inv.client?.name ?? inv.to_name ?? '—' }}</div>
                                    <div class="text-xs text-muted-foreground">{{ inv.invoice_number }} · due {{ formatDate(inv.due_date) }}</div>
                                </div>
                                <div class="grid shrink-0 justify-items-end gap-1">
                                    <span class="num text-sm font-medium">{{ formatMoney(inv.total, inv.currency) }}</span><StatusBadge
                                        :status="inv.display_status"
                                    />
                                </div>
                            </Link>
                        </li>
                    </ul>

                    <div v-if="!rows.length" class="px-6 py-14 text-center">
                        <p class="font-medium">No invoices match these filters</p>
                        <p class="mt-1 text-sm text-muted-foreground">Try another search, status or date.</p>
                        <button type="button" class="btn-secondary mt-4" @click="clearFilters">Clear filters</button>
                    </div>
                </div>

                <Pagination :page="invoices" noun="invoices" />
            </section>
        </template>

        <ConfirmDialog
            v-model:open="confirm.open"
            :title="`Delete ${confirm.label}?`"
            description="They go to the trash for 30 days, where you can restore them."
            confirm-label="Move to trash"
            :busy="busy"
            @confirm="bulk('delete', confirm.ids)"
        />
    </AuthenticatedLayout>
</template>
