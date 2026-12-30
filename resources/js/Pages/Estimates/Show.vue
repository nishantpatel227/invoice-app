<script setup lang="ts">
import { computed, ref } from 'vue';
import { Deferred, Link, router, usePage } from '@inertiajs/vue3';
import { DropdownMenuRoot, DropdownMenuTrigger, DropdownMenuPortal, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator } from 'reka-ui';
import {
    ArrowRightLeft,
    CircleCheck,
    Copy,
    CircleX,
    Download,
    Ellipsis,
    FileText,
    History,
    Mail,
    Pencil,
    Send,
    Trash2,
    Undo2,
    Eye,
    FileCheck,
} from 'lucide-vue-next';
import ActivityTimeline from '@/Components/activity/ActivityTimeline.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InvoicePaper from '@/Components/invoice/InvoicePaper.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import CopyLink from '@/Components/documents/CopyLink.vue';
import StatusSteps from '@/Components/documents/StatusSteps.vue';
import SendDocumentModal from '@/Components/documents/SendDocumentModal.vue';
import { formatMoney } from '@/lib/money';
import { daysFromToday, formatDate } from '@/lib/dates';
import { useCan } from '@/lib/can';
import clientsRoutes from '@/routes/clients';
import estimatesRoutes from '@/routes/estimates';
import invoicesRoutes from '@/routes/invoices';
import type { Business, EmailDefaults, EstimateStatus, HistoryEntry, Invoice, TaxCodes, Totals } from '@/types';

const can = useCan();
const props = defineProps<{
    estimate: Invoice;
    business: Business | null;
    portalUrl: string | null;
    emailDefaults: EmailDefaults;
    taxCodes: TaxCodes;
    history?: HistoryEntry[];
}>();

const est = computed(() => props.estimate);
const status = computed(() => est.value.display_status);
const converted = computed(() => !!est.value.converted_invoice);
const totals = computed<Totals>(() => {
    const subtotal = Number(est.value.subtotal);
    return {
        subtotal,
        discount: Number(est.value.discount_amount) || 0,
        taxes: est.value.tax_breakdown ?? [],
        taxTotal: Number(est.value.tax_total) || 0,
        shipping: Number(est.value.shipping) || 0,
        total: Number(est.value.total),
    };
});
const validText = computed(() => {
    if (converted.value) return `Invoiced as ${est.value.converted_invoice!.invoice_number}`;
    const d = daysFromToday(est.value.valid_until);
    if (d === null) return 'No expiry date';
    if (d < 0) return `Expired ${formatDate(est.value.valid_until)}`;
    if (d === 0) return 'Valid until today';
    return `Valid for ${d} more ${d === 1 ? 'day' : 'days'}`;
});

const answered = (kind: string) => props.history?.find((h) => h.kind === kind)?.at;
const steps = computed(() => {
    const no = est.value.status === 'declined';
    return [
        { label: 'Sent', icon: Send, done: true, at: est.value.sent_at },
        { label: 'Viewed', icon: Eye, done: !!est.value.viewed_at, at: est.value.viewed_at },
        no
            ? { label: 'Declined', icon: CircleX, done: true, at: answered('declined') }
            : {
                  label: 'Accepted',
                  icon: FileCheck,
                  done: est.value.status === 'accepted' || converted.value,
                  at: answered('accepted'),
              },
    ];
});

const busy = ref(false);
const sending = ref(est.value.status === 'draft' && can.value.edit && usePage().flash.composeEstimate === est.value.id);
const confirmDelete = ref(false);
const setStatus = (value: EstimateStatus) => router.put(estimatesRoutes.updateStatus(est.value.id).url, { status: value }, { preserveScroll: true });
function convert() {
    busy.value = true;
    router.post(estimatesRoutes.convert(est.value.id).url, {}, { onFinish: () => (busy.value = false) });
}
function destroy() {
    busy.value = true;
    router.delete(estimatesRoutes.destroy(est.value.id).url, { onFinish: () => (busy.value = false) });
}
</script>

<template>
    <AuthenticatedLayout :title="est.invoice_number" :crumbs="[{ label: 'Estimates', href: estimatesRoutes.index().url }]" wide document-actions>
        <template #subtitle>{{ est.client?.name ?? est.to_name ?? 'No client' }} · {{ formatMoney(est.total, est.currency) }}</template>
        <template #actions>
            <a :href="estimatesRoutes.download(est.id).url" target="_blank" class="btn-secondary max-sm:px-4"
                ><Download class="ic max-sm:hidden" />Download PDF</a
            >
            <Link v-if="can.edit && !converted" :href="estimatesRoutes.edit(est.id).url" class="btn-secondary max-sm:px-4"
                ><Pencil class="ic max-sm:hidden" />Edit</Link
            >
            <Link v-if="est.converted_invoice" :href="invoicesRoutes.show(est.converted_invoice.id).url" class="btn-primary max-sm:px-4"
                ><FileText class="ic max-sm:hidden" />Open {{ est.converted_invoice.invoice_number }}</Link
            >
            <button v-else-if="can.edit && est.status === 'draft'" type="button" class="btn-primary max-sm:px-4" @click="sending = true">
                <Send class="ic max-sm:hidden" />Send
            </button>
            <button v-else-if="can.edit" type="button" class="btn-primary max-sm:px-4" :disabled="busy" @click="convert">
                <ArrowRightLeft class="ic max-sm:hidden" />Turn into invoice
            </button>
            <DropdownMenuRoot v-if="can.edit && !converted">
                <DropdownMenuTrigger class="btn-secondary w-10 px-0" aria-label="More actions"><Ellipsis class="ic" /></DropdownMenuTrigger>
                <DropdownMenuPortal>
                    <DropdownMenuContent align="end" :side-offset="8" class="menu pop w-60">
                        <DropdownMenuItem v-if="est.status === 'draft'" class="menu-i" @select="setStatus('sent')"
                            ><CircleCheck class="ic text-muted-foreground" />Mark sent without emailing</DropdownMenuItem
                        >
                        <DropdownMenuItem v-if="est.status === 'draft'" class="menu-i" @select="convert"
                            ><ArrowRightLeft class="ic text-muted-foreground" />Turn into invoice</DropdownMenuItem
                        >
                        <DropdownMenuItem v-if="est.status !== 'draft'" class="menu-i" @select="sending = true"
                            ><Mail class="ic text-muted-foreground" />Email again</DropdownMenuItem
                        >
                        <DropdownMenuItem v-if="est.status !== 'accepted'" class="menu-i" @select="setStatus('accepted')"
                            ><CircleCheck class="ic text-muted-foreground" />Mark accepted</DropdownMenuItem
                        >
                        <DropdownMenuItem v-if="est.status !== 'declined'" class="menu-i" @select="setStatus('declined')"
                            ><CircleX class="ic text-muted-foreground" />Mark declined</DropdownMenuItem
                        >
                        <DropdownMenuItem v-if="est.status !== 'draft'" class="menu-i" @select="setStatus('draft')"
                            ><Undo2 class="ic text-muted-foreground" />Back to draft</DropdownMenuItem
                        >
                        <DropdownMenuItem class="menu-i" @select="router.post(estimatesRoutes.duplicate(est.id).url)"
                            ><Copy class="ic text-muted-foreground" />Duplicate</DropdownMenuItem
                        >
                        <DropdownMenuSeparator class="my-1 h-px bg-border" />
                        <DropdownMenuItem class="menu-i text-destructive" @select="confirmDelete = true"
                            ><Trash2 class="ic" />Delete</DropdownMenuItem
                        >
                    </DropdownMenuContent>
                </DropdownMenuPortal>
            </DropdownMenuRoot>
        </template>

        <div class="grid grid-cols-1 gap-stack lg:grid-cols-main-aside">
            <div class="rise" style="--i: 1">
                <InvoicePaper
                    :invoice="est"
                    :client="est.client"
                    :totals="totals"
                    :currency="est.currency"
                    :business="business"
                    :tax-codes="taxCodes"
                    kind="estimate"
                    :status="status"
                />
            </div>
            <!-- On phones the amount comes before the paper, the rest after it -->
            <aside class="grid content-start gap-stack max-lg:contents">
                <section class="panel rise max-lg:order-first" style="--i: 2">
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-muted-foreground">Estimate total</span><StatusBadge :status="status" />
                    </div>
                    <div class="money num mt-3 text-3xl tracking-tight">{{ formatMoney(est.total, est.currency) }}</div>
                    <p class="mt-1 text-sm" :class="status === 'expired' ? 'text-partial-fg' : 'text-muted-foreground'">{{ validText }}</p>
                    <StatusSteps v-if="est.status !== 'draft'" :steps="steps" />
                    <p v-if="est.status === 'sent' && !converted" class="mt-3 rounded-md bg-muted/60 p-3 text-xs text-muted-foreground">
                        Your client can accept or decline it from the link. You’ll see their answer in the timeline.
                    </p>
                    <div v-if="portalUrl" class="mt-4">
                        <CopyLink :url="portalUrl" label="Link for your client to view and accept" />
                    </div>
                </section>
                <section class="panel rise text-sm" style="--i: 3">
                    <dl class="grid gap-3">
                        <div class="flex justify-between gap-3">
                            <dt class="text-muted-foreground">Client</dt>
                            <dd class="truncate">
                                <Link
                                    v-if="est.client"
                                    :href="clientsRoutes.show(est.client.id).url"
                                    class="tap-area font-medium text-primary hover:underline"
                                    >{{ est.client.name }}</Link><span v-else>{{ est.to_name || '—' }}</span>
                            </dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-muted-foreground">Issued</dt>
                            <dd>{{ formatDate(est.date) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-muted-foreground">Valid until</dt>
                            <dd>{{ formatDate(est.valid_until) }}</dd>
                        </div>
                        <div v-if="est.po_number" class="flex justify-between gap-3">
                            <dt class="text-muted-foreground">PO</dt>
                            <dd>{{ est.po_number }}</dd>
                        </div>
                        <div v-if="est.viewed_at" class="flex justify-between gap-3">
                            <dt class="text-muted-foreground">Client viewed</dt>
                            <dd>{{ formatDate(est.viewed_at.slice(0, 10)) }}</dd>
                        </div>
                    </dl>
                </section>
                <section class="panel rise" style="--i: 4" aria-labelledby="h-history">
                    <h2 id="h-history" class="ct mb-4"><History aria-hidden="true" />Timeline</h2>
                    <Deferred data="history">
                        <template #fallback
                            ><div class="grid gap-4">
                                <div v-for="n in 3" :key="n" class="flex gap-3">
                                    <span class="skel h-8 w-8 rounded-full"></span
                                    ><span class="grid flex-1 gap-2 pt-1"
                                        ><span class="skel h-3 w-4/5"></span><span class="skel h-3 w-1/3"></span
                                    ></span>
                                </div></div
                        ></template>
                        <ActivityTimeline v-if="history?.length" :entries="history" />
                        <p v-else class="text-sm text-muted-foreground">When it’s sent, viewed and answered, it shows here.</p>
                    </Deferred>
                </section>
            </aside>
        </div>

        <SendDocumentModal v-model:open="sending" :url="estimatesRoutes.send(est.id).url" :defaults="emailDefaults" label="estimate" />
        <ConfirmDialog
            v-model:open="confirmDelete"
            :title="`Delete ${est.invoice_number}?`"
            description="It goes to the trash for 30 days, where you can restore it."
            confirm-label="Move to trash"
            :busy="busy"
            @confirm="destroy"
        />
    </AuthenticatedLayout>
</template>
