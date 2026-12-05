<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { FileText, RotateCcw, Trash2, Users } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import { formatMoney } from '@/lib/money';
import { formatDateTime, timeAgo } from '@/lib/dates';
import { useCan } from '@/lib/can';

const props = defineProps({ invoices: Array, clients: Array, trashDays: Number });
const can = useCan();

const tab = ref(props.invoices.length || !props.clients.length ? 'invoice' : 'client');
const rows = computed(() => (tab.value === 'invoice' ? props.invoices : props.clients));
const busy = ref(false);

function restore(ids) {
    busy.value = true;
    router.post(route('trash.restore'), { type: tab.value, ids }, { preserveScroll: true, onFinish: () => (busy.value = false) });
}

// Deleting for good always asks first
const forever = ref(null);
const foreverOpen = computed({ get: () => !!forever.value, set: (v) => !v && (forever.value = null) });
function destroy() {
    busy.value = true;
    router.delete(route('trash.destroy'), { data: { type: tab.value, ids: forever.value.ids }, preserveScroll: true, onFinish: () => { busy.value = false; forever.value = null; } });
}
const askAll = () => (forever.value = { ids: rows.value.map((r) => r.id), label: `all ${rows.value.length} ${tab.value === 'invoice' ? 'invoices' : 'clients'} in the trash` });
</script>

<template>
    <AuthenticatedLayout title="Trash" :subtitle="`Deleted invoices and clients stay here for ${trashDays} days, then they're gone for good.`">
        <template v-if="can.edit && rows.length" #actions>
            <button type="button" class="btn-secondary text-destructive" :disabled="busy" @click="askAll"><Trash2 class="ic" />Empty {{ tab === 'invoice' ? 'invoices' : 'clients' }}</button>
        </template>

        <div class="rise mb-5 inline-flex rounded-xl bg-muted p-1 text-sm" role="tablist" style="--i: 1">
            <button type="button" role="tab" class="flex items-center gap-2 rounded-lg px-3 py-1.5" :aria-selected="tab === 'invoice'" :class="tab === 'invoice' ? 'bg-card font-medium shadow-sm' : 'text-muted-foreground'" @click="tab = 'invoice'">Invoices <span class="text-xs text-muted-foreground">{{ invoices.length }}</span></button>
            <button type="button" role="tab" class="flex items-center gap-2 rounded-lg px-3 py-1.5" :aria-selected="tab === 'client'" :class="tab === 'client' ? 'bg-card font-medium shadow-sm' : 'text-muted-foreground'" @click="tab = 'client'">Clients <span class="text-xs text-muted-foreground">{{ clients.length }}</span></button>
        </div>

        <section v-if="rows.length" class="panel rise overflow-hidden p-0" style="--i: 2">
            <ul class="divide-y divide-border">
                <li v-for="r in rows" :key="r.id" class="flex flex-wrap items-center gap-3 px-5 py-3.5">
                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground"><component :is="tab === 'invoice' ? FileText : Users" class="ic" /></span>
                    <div class="min-w-40 flex-1">
                        <div class="truncate text-sm font-medium">{{ r.title }} <span v-if="r.total !== undefined" class="num font-normal text-muted-foreground">· {{ formatMoney(r.total, r.currency) }}</span></div>
                        <div class="truncate text-xs text-muted-foreground">{{ r.subtitle ? r.subtitle + ' · ' : '' }}deleted <time :datetime="r.deleted_at" :title="formatDateTime(r.deleted_at)">{{ timeAgo(r.deleted_at) }}</time></div>
                    </div>
                    <span class="text-xs" :class="r.days_left <= 3 ? 'text-(--overdue-fg)' : 'text-muted-foreground'">{{ r.days_left === 0 ? 'Goes today' : `${r.days_left} ${r.days_left === 1 ? 'day' : 'days'} left` }}</span>
                    <template v-if="can.edit">
                        <button type="button" class="btn-secondary btn-sm" :disabled="busy" @click="restore([r.id])"><RotateCcw class="ic" />Restore</button>
                        <button type="button" class="btn-icon h-8 w-8 text-muted-foreground hover:text-destructive" :aria-label="`Delete ${r.title} for good`" @click="forever = { ids: [r.id], label: r.title }"><Trash2 class="ic" /></button>
                    </template>
                </li>
            </ul>
        </section>
        <EmptyState v-else :icon="Trash2" :title="`No deleted ${tab === 'invoice' ? 'invoices' : 'clients'}`" :description="`When you delete ${tab === 'invoice' ? 'an invoice' : 'a client'}, it waits here for ${trashDays} days in case you change your mind.`" class="rise" style="--i: 2" />

        <ConfirmDialog v-model:open="foreverOpen" :title="`Delete ${forever?.label} for good?`" description="This can't be undone. They won't come back from the trash." confirm-label="Delete for good" :busy="busy" @confirm="destroy" />
    </AuthenticatedLayout>
</template>
