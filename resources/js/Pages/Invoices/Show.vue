<script setup>
import { computed, ref } from 'vue';
import { Deferred, Link, router } from '@inertiajs/vue3';
import { DropdownMenuRoot, DropdownMenuTrigger, DropdownMenuPortal, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator } from 'reka-ui';
import { CircleCheck, Download, Ellipsis, History, Pencil, Send, Trash2, Undo2 } from 'lucide-vue-next';
import ActivityTimeline from '@/Components/activity/ActivityTimeline.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InvoicePaper from '@/Components/invoice/InvoicePaper.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import { formatMoney } from '@/lib/money';
import { daysFromToday, formatDate } from '@/lib/dates';
import { useCan } from '@/lib/can';

const can = useCan();
const props = defineProps({ invoice: Object, history: Array });

const status = computed(() => props.invoice.display_status);
const subtotal = computed(() => props.invoice.items.reduce((s, i) => s + Number(i.amount), 0));
const totals = computed(() => {
    const discount = (subtotal.value * (props.invoice.discount || 0)) / 100;
    const tax = ((subtotal.value - discount) * (props.invoice.tax_percent || 0)) / 100;
    return { subtotal: subtotal.value, discount, tax, taxLabel: `Tax ${props.invoice.tax_percent}%`, shipping: props.invoice.shipping || 0, total: props.invoice.total };
});
const paper = computed(() => ({ ...props.invoice, terms_label: props.invoice.payment_terms }));

const dueText = computed(() => {
    const d = daysFromToday(props.invoice.due_date);
    if (d === null) return 'No due date';
    if (status.value === 'paid') return `Was due ${formatDate(props.invoice.due_date)}`;
    if (d < 0) return `${-d} ${-d === 1 ? 'day' : 'days'} overdue`;
    if (d === 0) return 'Due today';
    return `Due in ${d} ${d === 1 ? 'day' : 'days'}`;
});

const busy = ref(false);
function setStatus(value) {
    busy.value = true;
    router.put(route('invoices.updateStatus', props.invoice.id), { status: value }, { preserveScroll: true, onFinish: () => (busy.value = false) });
}
const confirmDelete = ref(false);
function destroy() {
    busy.value = true;
    router.delete(route('invoices.destroy', props.invoice.id), { onFinish: () => (busy.value = false) });
}
</script>

<template>
    <AuthenticatedLayout :title="invoice.invoice_number" :crumbs="[{ label: 'Invoices', href: route('invoices.index') }]" wide>
        <template #subtitle>{{ invoice.client?.name ?? 'No client' }} · {{ formatMoney(invoice.total, invoice.currency) }}</template>
        <template #actions>
            <a :href="route('invoices.download', invoice.id)" target="_blank" class="btn-secondary"><Download class="ic" />PDF</a>
            <Link v-if="can.edit" :href="route('invoices.edit', invoice.id)" class="btn-secondary"><Pencil class="ic" />Edit</Link>
            <button v-if="can.edit && invoice.status === 'draft'" type="button" class="btn-primary" :disabled="busy" @click="setStatus('sent')"><Send class="ic" />Mark sent</button>
            <button v-else-if="can.edit && invoice.status === 'sent'" type="button" class="btn-primary" :disabled="busy" @click="setStatus('paid')"><CircleCheck class="ic" />Mark paid</button>
            <DropdownMenuRoot v-if="can.edit">
                <DropdownMenuTrigger class="btn-icon border border-border bg-card" aria-label="More actions"><Ellipsis class="ic" /></DropdownMenuTrigger>
                <DropdownMenuPortal>
                    <DropdownMenuContent align="end" :side-offset="8" class="menu pop w-52">
                        <DropdownMenuItem v-if="invoice.status !== 'draft'" class="menu-i" @select="setStatus('draft')"><Undo2 class="ic text-muted-foreground" />Back to draft</DropdownMenuItem>
                        <DropdownMenuItem v-if="invoice.status === 'paid'" class="menu-i" @select="setStatus('sent')"><Undo2 class="ic text-muted-foreground" />Mark unpaid</DropdownMenuItem>
                        <DropdownMenuSeparator v-if="invoice.status !== 'draft'" class="my-1 h-px bg-border" />
                        <DropdownMenuItem class="menu-i text-destructive" @select="confirmDelete = true"><Trash2 class="ic" />Delete</DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenuPortal>
            </DropdownMenuRoot>
        </template>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
            <div class="rise" style="--i: 1"><InvoicePaper :invoice="paper" :client="invoice.client" :totals="totals" :currency="invoice.currency" /></div>
            <aside class="grid content-start gap-4">
                <section class="panel rise" style="--i: 2">
                    <div class="flex items-center justify-between"><span class="text-sm text-muted-foreground">Status</span><StatusBadge :status="status" /></div>
                    <div class="num mt-3 text-3xl font-semibold tracking-tight">{{ formatMoney(invoice.total, invoice.currency) }}</div>
                    <p class="mt-1 text-sm" :class="status === 'overdue' ? 'text-(--overdue-fg)' : 'text-muted-foreground'">{{ dueText }}</p>
                </section>
                <section class="panel rise text-sm" style="--i: 3">
                    <dl class="grid gap-3">
                        <div class="flex justify-between gap-3"><dt class="text-muted-foreground">Client</dt><dd class="truncate"><Link v-if="invoice.client" :href="route('clients.show', invoice.client.id)" class="font-medium text-primary hover:underline">{{ invoice.client.name }}</Link><span v-else>—</span></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted-foreground">Issued</dt><dd>{{ formatDate(invoice.date) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted-foreground">Due</dt><dd>{{ formatDate(invoice.due_date) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted-foreground">Terms</dt><dd>{{ invoice.payment_terms || '—' }}</dd></div>
                        <div v-if="invoice.po_number" class="flex justify-between gap-3"><dt class="text-muted-foreground">PO</dt><dd>{{ invoice.po_number }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted-foreground">Currency</dt><dd>{{ invoice.currency }}</dd></div>
                    </dl>
                </section>
                <section class="panel rise" style="--i: 4" aria-labelledby="h-history">
                    <h3 id="h-history" class="mb-4 flex items-center gap-2 font-semibold"><History class="h-4 w-4 text-muted-foreground" />History</h3>
                    <Deferred data="history">
                        <template #fallback>
                            <div class="grid gap-4"><div v-for="n in 3" :key="n" class="flex gap-3"><span class="skel h-8 w-8 rounded-full"></span><span class="grid flex-1 gap-1.5 pt-1"><span class="skel h-3 w-4/5"></span><span class="skel h-3 w-1/3"></span></span></div></div>
                        </template>
                        <ActivityTimeline v-if="history?.length" :entries="history" />
                        <p v-else class="text-sm text-muted-foreground">Changes to this invoice will show here, with who made them.</p>
                    </Deferred>
                </section>
            </aside>
        </div>

        <ConfirmDialog v-model:open="confirmDelete" :title="`Delete ${invoice.invoice_number}?`" description="It goes to the trash for 30 days, where you can restore it." confirm-label="Move to trash" :busy="busy" @confirm="destroy" />
    </AuthenticatedLayout>
</template>
