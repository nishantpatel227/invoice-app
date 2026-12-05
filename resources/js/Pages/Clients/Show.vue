<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Mail, MapPin, Pencil, Phone, Plus, Trash2 } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import Avatar from '@/Components/ui/Avatar.vue';
import { formatMoney } from '@/lib/money';
import { formatDate } from '@/lib/dates';
import { useCan } from '@/lib/can';
import clientsRoutes from '@/routes/clients';
import invoicesRoutes from '@/routes/invoices';
import type { Client, Invoice } from '@/types';

const can = useCan();
const props = defineProps<{
    client: Client;
    stats: { outstanding: number; collected: number; overdue: number; count: number };
    invoices: Invoice[];
}>();

const currency = computed(() => props.client.currency || 'CAD');
const address = (p: 'billing' | 'shipping') =>
    [
        props.client[`${p}_address_line1`],
        props.client[`${p}_address_line2`],
        [props.client[`${p}_city`], props.client[`${p}_state`], props.client[`${p}_postal_code`]].filter(Boolean).join(' '),
        props.client[`${p}_country`],
    ]
        .filter(Boolean)
        .join('\n');
const phone = computed(() =>
    [props.client.phone_business || props.client.phone_personal, props.client.phone_extension && `ext. ${props.client.phone_extension}`]
        .filter(Boolean)
        .join(' '),
);

const confirmOpen = ref(false);
const busy = ref(false);
function destroy() {
    busy.value = true;
    router.delete(clientsRoutes.destroy(props.client.id).url, { onFinish: () => (busy.value = false) });
}
</script>

<template>
    <AuthenticatedLayout
        :title="client.name"
        :crumbs="[{ label: 'Clients', href: clientsRoutes.index().url }]"
        :subtitle="client.company_name || (client.type === 'business' ? 'Business' : 'Person')"
    >
        <template #actions>
            <button
                v-if="can.edit"
                type="button"
                class="btn-icon border border-border bg-card text-destructive"
                aria-label="Delete client"
                @click="confirmOpen = true"
            >
                <Trash2 class="ic" />
            </button>
            <Link v-if="can.edit" :href="clientsRoutes.edit(client.id).url" class="btn-secondary"><Pencil class="ic" />Edit</Link>
            <Link v-if="can.edit" :href="invoicesRoutes.create({ query: { client: client.id } }).url" class="btn-primary"
                ><Plus class="ic" />New invoice</Link
            >
        </template>

        <div class="grid grid-cols-2 gap-3 md:gap-4 lg:grid-cols-4">
            <div class="panel rise" style="--i: 1">
                <div class="text-sm text-muted-foreground">Outstanding</div>
                <div class="num mt-1 text-xl font-semibold md:text-2xl">{{ formatMoney(stats.outstanding, currency) }}</div>
            </div>
            <div class="panel rise" style="--i: 2">
                <div class="text-sm text-muted-foreground">Collected</div>
                <div class="num mt-1 text-xl font-semibold md:text-2xl">{{ formatMoney(stats.collected, currency) }}</div>
            </div>
            <div class="panel rise" style="--i: 3">
                <div class="text-sm text-muted-foreground">Overdue</div>
                <div class="num mt-1 text-xl font-semibold md:text-2xl" :class="stats.overdue > 0 && 'text-(--overdue-fg)'">{{ stats.overdue }}</div>
            </div>
            <div class="panel rise" style="--i: 4">
                <div class="text-sm text-muted-foreground">Invoices</div>
                <div class="num mt-1 text-xl font-semibold md:text-2xl">{{ stats.count }}</div>
            </div>
        </div>

        <div class="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-[320px_minmax(0,1fr)]">
            <section class="panel rise text-sm" style="--i: 5">
                <div class="mb-4 flex items-center gap-3">
                    <Avatar :name="client.name" size="h-12 w-12 text-lg" />
                    <div class="min-w-0">
                        <div class="truncate font-semibold">{{ client.name }}</div>
                        <div class="truncate text-muted-foreground">{{ client.contact_person || currency }}</div>
                    </div>
                </div>
                <dl class="grid gap-3">
                    <div v-if="client.email" class="flex gap-3">
                        <Mail class="ic mt-0.5 text-muted-foreground" /><a
                            :href="`mailto:${client.email}`"
                            class="truncate text-primary hover:underline"
                            >{{ client.email }}</a
                        >
                    </div>
                    <div v-if="phone" class="flex gap-3">
                        <Phone class="ic mt-0.5 text-muted-foreground" /><span>{{ phone }}</span>
                    </div>
                    <div v-if="address('billing')" class="flex gap-3">
                        <MapPin class="ic mt-0.5 text-muted-foreground" /><span class="whitespace-pre-line">{{ address('billing') }}</span>
                    </div>
                    <div v-if="client.tax_number" class="flex justify-between gap-3 border-t border-border pt-3">
                        <dt class="text-muted-foreground">Tax number</dt>
                        <dd>{{ client.tax_number }}</dd>
                    </div>
                    <div class="flex justify-between gap-3" :class="!client.tax_number && 'border-t border-border pt-3'">
                        <dt class="text-muted-foreground">Currency</dt>
                        <dd>{{ currency }}</dd>
                    </div>
                    <div v-if="address('shipping') && address('shipping') !== address('billing')" class="border-t border-border pt-3">
                        <dt class="mb-1 text-muted-foreground">Ships to</dt>
                        <dd class="whitespace-pre-line">{{ address('shipping') }}</dd>
                    </div>
                    <div v-if="client.notes" class="border-t border-border pt-3">
                        <dt class="mb-1 text-muted-foreground">Notes</dt>
                        <dd class="whitespace-pre-line">{{ client.notes }}</dd>
                    </div>
                </dl>
            </section>

            <section class="panel rise p-0" style="--i: 6">
                <div class="flex items-center justify-between gap-3 px-5 pt-5 pb-3">
                    <h3 class="text-lg font-semibold">Invoices</h3>
                    <Link
                        v-if="stats.count > invoices.length"
                        :href="invoicesRoutes.index({ query: { client: client.id } }).url"
                        class="text-sm font-medium text-primary hover:underline"
                        >View all {{ stats.count }}</Link
                    >
                </div>
                <ul v-if="invoices.length" class="divide-y divide-border">
                    <li v-for="inv in invoices" :key="inv.id">
                        <Link
                            :href="invoicesRoutes.show(inv.id).url"
                            class="flex items-center justify-between gap-3 px-5 py-3 transition-colors hover:bg-muted/60"
                        >
                            <div class="min-w-0">
                                <div class="text-sm font-medium">{{ inv.invoice_number }}</div>
                                <div class="text-xs text-muted-foreground">
                                    Issued {{ formatDate(inv.date) }} · due {{ formatDate(inv.due_date) }}
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-3">
                                <StatusBadge :status="inv.display_status" /><span class="num w-28 text-right text-sm font-medium">{{
                                    formatMoney(inv.total, inv.currency)
                                }}</span>
                            </div>
                        </Link>
                    </li>
                </ul>
                <div v-else class="px-5 pb-6 text-sm text-muted-foreground">
                    No invoices for {{ client.name }} yet.
                    <Link
                        v-if="can.edit"
                        :href="invoicesRoutes.create({ query: { client: client.id } }).url"
                        class="font-medium text-primary hover:underline"
                        >Create one</Link
                    >.
                </div>
            </section>
        </div>

        <ConfirmDialog
            v-model:open="confirmOpen"
            :title="`Delete ${client.name}?`"
            description="They go to the trash for 30 days, where you can restore them. Their invoices are kept."
            confirm-label="Move to trash"
            :busy="busy"
            @confirm="destroy"
        />
    </AuthenticatedLayout>
</template>
