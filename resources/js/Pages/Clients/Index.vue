<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Plus, Search, Trash2, Users, X } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import SortHeader from '@/Components/ui/SortHeader.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import Avatar from '@/Components/ui/Avatar.vue';
import { useFilters } from '@/Composables/useFilters';
import { useSelection } from '@/Composables/useSelection';
import { formatMoney } from '@/lib/money';
import { plural } from '@/lib/utils';
import { useCan } from '@/lib/can';
import clientsRoutes from '@/routes/clients';
import type { Client, Paginated } from '@/types';

interface ClientRow extends Client {
    is_active: boolean;
    invoices_count: number;
    overdue_count: number;
    outstanding: number;
}

const can = useCan();
const props = defineProps<{
    clients: Paginated<ClientRow>;
    filters: { q: string; sort: string; dir: string };
    total: number;
}>();

const { filters, loading, sortBy } = useFilters(clientsRoutes.index().url, { q: props.filters.q, sort: props.filters.sort, dir: props.filters.dir });
const rows = computed(() => props.clients.data);
const sel = useSelection(() => rows.value);

const busy = ref(false);
const confirmOpen = ref(false);
function destroySelected() {
    busy.value = true;
    router.post(
        clientsRoutes.bulk().url,
        { action: 'delete', ids: [...sel.selected.value] },
        {
            preserveScroll: true,
            onSuccess: () => sel.clear(),
            onFinish: () => {
                busy.value = false;
                confirmOpen.value = false;
            },
        },
    );
}
</script>

<template>
    <AuthenticatedLayout title="Clients" :subtitle="plural(total, 'client')">
        <template #actions>
            <Link v-if="can.edit" :href="clientsRoutes.create().url" class="btn-primary"><Plus class="ic" />New client</Link>
        </template>

        <EmptyState
            v-if="!total"
            :icon="Users"
            title="No clients yet"
            description="Add the people and businesses you bill. Their details fill in every invoice automatically."
            class="rise"
            style="--i: 1"
        >
            <Link v-if="can.edit" :href="clientsRoutes.create().url" class="btn-primary"><Plus class="ic" />Add your first client</Link>
        </EmptyState>

        <section v-else class="panel rise p-0" style="--i: 1">
            <div
                v-if="sel.count.value"
                class="flex flex-wrap items-center gap-2 border-b border-border bg-primary-soft px-4 py-3 text-sm text-primary-soft-foreground"
            >
                <b class="mr-2 font-medium">{{ sel.count.value }} selected</b>
                <button type="button" class="btn-secondary btn-sm text-destructive" @click="confirmOpen = true"><Trash2 class="ic" />Delete</button>
                <button type="button" class="btn-icon ml-auto h-8 w-8" aria-label="Clear selection" @click="sel.clear()"><X class="ic" /></button>
            </div>
            <div v-else class="border-b border-border p-4">
                <div class="relative max-w-md">
                    <Search class="ic absolute top-1/2 left-3 -translate-y-1/2 text-muted-foreground" />
                    <input
                        v-model="filters.q"
                        type="search"
                        class="field pl-9"
                        placeholder="Search name, company or email"
                        aria-label="Search clients"
                    />
                </div>
            </div>

            <div :class="loading && 'opacity-60 transition-opacity'">
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-sm">
                        <thead class="bg-muted/60 text-left text-xs text-muted-foreground">
                            <tr>
                                <th v-if="can.edit" class="w-10 py-2.5 pl-4">
                                    <input
                                        type="checkbox"
                                        class="h-4 w-4 rounded accent-(--primary)"
                                        :checked="sel.all.value"
                                        :indeterminate="sel.some.value"
                                        aria-label="Select all on this page"
                                        @change="sel.toggleAll()"
                                    />
                                </th>
                                <th class="px-2 py-2.5">
                                    <SortHeader column="name" :sort="filters.sort" :dir="filters.dir" @sort="sortBy($event)">Client</SortHeader>
                                </th>
                                <th class="px-2 py-2.5 font-medium">Email</th>
                                <th class="px-2 py-2.5 text-right">
                                    <SortHeader
                                        column="invoices_count"
                                        :sort="filters.sort"
                                        :dir="filters.dir"
                                        align="right"
                                        @sort="sortBy($event, 'desc')"
                                        >Invoices</SortHeader
                                    >
                                </th>
                                <th class="px-4 py-2.5 text-right">
                                    <SortHeader
                                        column="outstanding"
                                        :sort="filters.sort"
                                        :dir="filters.dir"
                                        align="right"
                                        @sort="sortBy($event, 'desc')"
                                        >Outstanding</SortHeader
                                    >
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="c in rows"
                                :key="c.id"
                                class="cursor-pointer transition-colors hover:bg-muted/60"
                                :class="sel.selected.value.has(c.id) && 'bg-primary-soft/50'"
                                @click="router.visit(clientsRoutes.show(c.id).url)"
                            >
                                <td v-if="can.edit" class="py-3 pl-4" @click.stop>
                                    <input
                                        type="checkbox"
                                        class="h-4 w-4 rounded accent-(--primary)"
                                        :checked="sel.selected.value.has(c.id)"
                                        :aria-label="`Select ${c.name}`"
                                        @change="sel.toggle(c.id)"
                                    />
                                </td>
                                <td class="px-2 py-3">
                                    <div class="flex items-center gap-3">
                                        <Avatar :name="c.name" />
                                        <div class="min-w-0">
                                            <Link
                                                :href="clientsRoutes.show(c.id).url"
                                                class="block truncate font-medium hover:text-primary"
                                                @click.stop
                                                >{{ c.name }}</Link
                                            >
                                            <span class="block truncate text-xs text-muted-foreground">{{
                                                [c.company_name !== c.name && c.company_name, c.city].filter(Boolean).join(' · ') || c.currency
                                            }}</span>
                                        </div>
                                        <span v-if="!c.is_active" class="badge b-void">Inactive</span>
                                    </div>
                                </td>
                                <td class="max-w-56 truncate px-2 py-3 text-muted-foreground">{{ c.email || '—' }}</td>
                                <td class="num px-2 py-3 text-right">
                                    {{ c.invoices_count
                                    }}<span v-if="c.overdue_count" class="ml-2 rounded-full bg-(--overdue-bg) px-2 py-0.5 text-xs text-(--overdue-fg)"
                                        >{{ c.overdue_count }} overdue</span
                                    >
                                </td>
                                <td class="num px-4 py-3 text-right font-medium whitespace-nowrap">
                                    {{ c.outstanding ? formatMoney(c.outstanding, c.currency) : '—' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <ul class="divide-y divide-border md:hidden">
                    <li v-for="c in rows" :key="c.id">
                        <Link :href="clientsRoutes.show(c.id).url" class="flex items-center gap-3 px-4 py-3 transition-colors hover:bg-muted/60">
                            <Avatar :name="c.name" />
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium">{{ c.name }}</div>
                                <div class="truncate text-xs text-muted-foreground">
                                    {{ plural(c.invoices_count, 'invoice') }}{{ c.overdue_count ? ` · ${c.overdue_count} overdue` : '' }}
                                </div>
                            </div>
                            <span class="num shrink-0 text-sm font-medium">{{ c.outstanding ? formatMoney(c.outstanding, c.currency) : '' }}</span>
                        </Link>
                    </li>
                </ul>
                <div v-if="!rows.length" class="px-6 py-14 text-center">
                    <p class="font-medium">No clients match “{{ filters.q }}”</p>
                    <button type="button" class="btn-secondary mt-4" @click="filters.q = ''">Clear search</button>
                </div>
            </div>
            <Pagination :page="clients" noun="clients" />
        </section>

        <ConfirmDialog
            v-model:open="confirmOpen"
            :title="`Delete ${plural(sel.count.value, 'client')}?`"
            description="They go to the trash for 30 days, where you can restore them. Their invoices are kept."
            confirm-label="Move to trash"
            :busy="busy"
            @confirm="destroySelected"
        />
    </AuthenticatedLayout>
</template>
