<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { FilePlus2, Paperclip, Pencil, Plus, Receipt, Search, Trash2 } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import Modal from '@/Components/ui/Modal.vue';
import Field from '@/Components/ui/Field.vue';
import SelectField from '@/Components/ui/SelectField.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import { useFilters } from '@/Composables/useFilters';
import { useSelection } from '@/Composables/useSelection';
import { formatMoney } from '@/lib/money';
import { formatDate, today } from '@/lib/dates';
import { plural } from '@/lib/utils';
import { useCan } from '@/lib/can';
import expensesRoutes from '@/routes/expenses';
import invoicesRoutes from '@/routes/invoices';
import type { Expense, Paginated } from '@/types';

interface UnbilledGroup {
    client: { id: number; name: string };
    currency: string;
    count: number;
    amount: number;
    ids: number[];
}
interface Draft {
    id: number;
    invoice_number: string;
    client_id: number;
    currency: string;
    total: number;
}

const can = useCan();
const props = defineProps<{
    expenses: Paginated<Expense>;
    filters: { q: string; status: string; client: number | null };
    total: number;
    unbilled: UnbilledGroup[];
    clients: { id: number; name: string; currency: string | null }[];
    drafts: Draft[];
    frequencies: Record<string, string>;
    categories: Record<string, string>;
    currency: string;
    receiptTypes: string[];
    receiptMaxMb: number;
}>();

const { filters, loading } = useFilters(expensesRoutes.index().url, {
    q: props.filters.q,
    status: props.filters.status,
    client: props.filters.client,
});
const rows = computed(() => props.expenses.data);
const statuses = [
    { value: 'all', label: 'All' },
    { value: 'recurring', label: 'Recurring' },
    { value: 'unbilled', label: 'Unbilled' },
    { value: 'billed', label: 'Billed' },
    { value: 'internal', label: 'Not billable' },
];

// Only unbilled, billable rows can be ticked, and only for one client at a time
const billable = (e: Expense) => e.billable && !!e.client && !e.invoice;
const sel = useSelection(() => rows.value.filter(billable));
const chosen = computed(() => rows.value.filter((e) => sel.selected.value.has(e.id)));
const mixed = computed(() => new Set(chosen.value.map((e) => `${e.client?.id}-${e.currency}`)).size > 1);

// Adding and editing
const editing = ref<Expense | Record<string, never> | null>(null);
const formOpen = computed({ get: () => editing.value !== null, set: (v) => !v && (editing.value = null) });
type ExpenseForm = {
    frequency: string;
    date: string;
    vendor: string;
    category: string;
    description: string;
    amount: number | string;
    tax_amount: number | string;
    currency: string;
    billable: boolean;
    client_id: number | null;
    receipt: File | null;
    remove_receipt: boolean;
};
const blank = (): ExpenseForm => ({
    frequency: '',
    date: today(),
    vendor: '',
    category: 'office',
    description: '',
    amount: '',
    tax_amount: '',
    currency: props.currency,
    billable: false,
    client_id: null,
    receipt: null,
    remove_receipt: false,
});
const form = useForm<ExpenseForm>(blank());
function edit(e: Expense | null = null) {
    form.defaults(
        e
            ? {
                  frequency: e.frequency ?? '',
                  date: e.date,
                  vendor: e.vendor,
                  category: e.category,
                  description: e.description ?? '',
                  amount: e.amount,
                  tax_amount: e.tax_amount || '',
                  currency: e.currency,
                  billable: e.billable,
                  client_id: e.client?.id ?? null,
                  receipt: null,
                  remove_receipt: false,
              }
            : blank(),
    );
    form.reset();
    form.clearErrors();
    editing.value = e ?? {};
}
const current = computed(() => (editing.value && 'id' in editing.value ? (editing.value as Expense) : null));
// Billing a client: the expense is usually in their currency
watch(
    () => form.client_id,
    (id) => {
        const c = props.clients.find((c) => c.id === id);
        if (c?.currency && !current.value) form.currency = c.currency;
    },
);
const onFile = (ev: Event) => (form.receipt = (ev.target as HTMLInputElement).files?.[0] ?? null);
function save() {
    if (form.processing) return;
    // Inertia sends multipart by itself when a receipt is attached; otherwise JSON
    const opts = { preserveScroll: true, onSuccess: () => (editing.value = null) };
    if (current.value) form.transform((d) => ({ ...d, _method: 'put' })).post(expensesRoutes.update(current.value.id).url, opts);
    else form.transform((d) => d).post(expensesRoutes.store().url, opts);
}

const removing = ref<Expense | null>(null);
const removingOpen = computed({ get: () => !!removing.value, set: (v) => !v && (removing.value = null) });
const remove = () =>
    removing.value && router.delete(expensesRoutes.destroy(removing.value.id).url, { preserveScroll: true, onFinish: () => (removing.value = null) });

// Billing: on a new invoice, or on a draft the client already has
const billing = ref<{ ids: number[]; client: { id: number; name: string }; currency: string; amount: number } | null>(null);
const billOpen = computed({ get: () => !!billing.value, set: (v) => !v && (billing.value = null) });
const billTo = ref<number | null>(null); // null = new invoice
const billBusy = ref(false);
const billError = ref<string | null>(null);
const draftsFor = computed(() =>
    billing.value ? props.drafts.filter((d) => d.client_id === billing.value!.client.id && d.currency === billing.value!.currency) : [],
);
function openBill(ids: number[], client: { id: number; name: string }, currency: string, amount: number) {
    billing.value = { ids, client, currency, amount };
    billTo.value = null;
    billError.value = null;
}
function billSelected() {
    const first = chosen.value[0];
    if (!first?.client || mixed.value) return;
    openBill(
        chosen.value.map((e) => e.id),
        first.client,
        first.currency,
        chosen.value.reduce((s, e) => s + e.amount, 0),
    );
}
function bill() {
    if (!billing.value || billBusy.value) return; // one request at a time: a second would find them already billed
    billBusy.value = true;
    billError.value = null;
    router.post(
        expensesRoutes.bill().url,
        { ids: billing.value.ids, invoice_id: billTo.value },
        {
            onError: (errors) => (billError.value = Object.values(errors)[0] ?? 'Something went wrong. Try again.'),
            onFinish: () => (billBusy.value = false),
        },
    );
}

const categoryLabel = (key: string) => props.categories[key] ?? key;
</script>

<template>
    <AuthenticatedLayout title="Expenses" subtitle="What the business spent, with receipts. Bill the billable ones on to clients at cost.">
        <template #actions
            ><button v-if="can.edit" type="button" class="btn-primary" data-test="add-expense" @click="edit()">
                <Plus class="ic" />Add expense
            </button></template
        >

        <EmptyState
            v-if="!total"
            :icon="Receipt"
            title="No expenses yet"
            description="Log what you spend, attach the receipt, and mark what a client should pay back. Billable expenses go on their next invoice in one click."
            class="rise"
            style="--i: 1"
        >
            <button v-if="can.edit" type="button" class="btn-primary" @click="edit()"><Plus class="ic" />Add your first expense</button>
        </EmptyState>

        <template v-else>
            <section v-if="unbilled.length" class="panel rise mb-5 p-0" style="--i: 1" aria-label="Ready to bill">
                <h2 class="px-4 pt-4 pb-1 font-semibold">Ready to bill</h2>
                <ul>
                    <li v-for="g in unbilled" :key="`${g.client.id}-${g.currency}`" class="flex flex-wrap items-center gap-3 px-4 py-3">
                        <div class="min-w-40 flex-1">
                            <div class="font-medium">{{ g.client.name }}</div>
                            <div class="text-sm text-muted-foreground">{{ plural(g.count, 'unbilled expense') }}</div>
                        </div>
                        <span class="num font-medium">{{ formatMoney(g.amount, g.currency) }}</span>
                        <button
                            v-if="can.edit"
                            type="button"
                            class="btn-secondary btn-sm"
                            :data-test="`bill-client-${g.client.id}`"
                            @click="openBill(g.ids, g.client, g.currency, g.amount)"
                        >
                            <FilePlus2 class="ic" />Bill {{ g.count === 1 ? 'it' : 'them' }}
                        </button>
                    </li>
                </ul>
            </section>

            <section class="panel rise p-0" style="--i: 2">
                <div class="flex flex-wrap items-center gap-3 p-4">
                    <div class="relative min-w-48 flex-1">
                        <Search class="ic absolute top-1/2 left-3 -translate-y-1/2 text-muted-foreground" />
                        <input
                            v-model="filters.q"
                            type="search"
                            class="field pl-9"
                            placeholder="Search vendors and notes"
                            aria-label="Search expenses"
                        />
                    </div>
                    <SelectField v-model="filters.status" class="w-40" aria-label="Show">
                        <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
                    </SelectField>
                    <SelectField v-model="filters.client" class="w-48" aria-label="Client">
                        <option :value="null">All clients</option>
                        <option v-for="c in clients" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </SelectField>
                </div>

                <div v-if="can.edit && sel.count.value" class="flex flex-wrap items-center gap-3 bg-muted/50 px-4 py-2.5 text-sm">
                    <span>{{ plural(sel.count.value, 'expense') }} selected</span>
                    <span v-if="mixed" class="text-(--overdue-fg)">Pick expenses for one client and currency at a time.</span>
                    <button type="button" class="btn-primary btn-sm ml-auto" :disabled="mixed" data-test="bill-selected" @click="billSelected">
                        <FilePlus2 class="ic" />Bill selected
                    </button>
                </div>

                <ul :class="loading && 'opacity-60'">
                    <li v-for="e in rows" :key="e.id" class="flex flex-wrap items-center gap-3 px-4 py-3.5" :data-test="`expense-${e.id}`">
                        <span class="w-5">
                            <input
                                v-if="can.edit && billable(e)"
                                type="checkbox"
                                class="check"
                                :checked="sel.selected.value.has(e.id)"
                                :aria-label="`Select the ${e.vendor} expense`"
                                @change="sel.toggle(e.id)"
                            />
                        </span>
                        <time :datetime="e.date" class="text-sm text-muted-foreground max-sm:order-2 max-sm:pl-8 sm:w-24">{{
                            formatDate(e.date)
                        }}</time>
                        <div class="min-w-0 flex-1 basis-[45%] sm:basis-48">
                            <div class="font-medium">
                                {{ e.vendor }}
                                <a
                                    v-if="e.receipt"
                                    :href="e.receipt.url"
                                    target="_blank"
                                    rel="noopener"
                                    class="ml-1 inline-flex align-middle text-muted-foreground hover:text-foreground"
                                    :aria-label="`Receipt for ${e.vendor}`"
                                    ><Paperclip class="ic"
                                /></a>
                            </div>
                            <div v-if="e.frequency" class="text-sm text-primary">
                                {{ frequencies[e.frequency] }} ·
                                {{ e.next_run_on ? `Next ${formatDate(e.next_run_on)}` : 'Paused. Edit and save to resume' }}
                            </div>
                            <div v-else-if="e.generated" class="text-xs text-muted-foreground">Automatically recorded</div>
                            <div class="line-clamp-1 text-sm text-muted-foreground">
                                {{ categoryLabel(e.category) }}<template v-if="e.description"> · {{ e.description }}</template>
                            </div>
                        </div>
                        <div class="min-w-0 text-sm max-sm:order-2 max-sm:flex-1 sm:w-44">
                            <template v-if="e.billable && e.client">
                                <div class="truncate">{{ e.client.name }}</div>
                                <Link v-if="e.invoice" :href="invoicesRoutes.show(e.invoice.id).url" class="text-xs text-primary hover:underline"
                                    >Billed on {{ e.invoice.invoice_number }}</Link
                                >
                                <span v-else class="text-xs text-(--overdue-fg)">Unbilled</span>
                            </template>
                            <span v-else class="text-xs text-muted-foreground">Not billable</span>
                        </div>
                        <div class="num text-right sm:w-32">
                            <div class="font-medium">{{ formatMoney(e.total, e.currency) }}</div>
                            <div v-if="e.tax_amount" class="text-xs text-muted-foreground">incl. {{ formatMoney(e.tax_amount, e.currency) }} tax</div>
                        </div>
                        <template v-if="can.edit">
                            <button
                                type="button"
                                class="btn-icon h-8 w-8 max-sm:order-2"
                                :aria-label="`Edit the ${e.vendor} expense`"
                                @click="edit(e)"
                            >
                                <Pencil class="ic" />
                            </button>
                            <button
                                type="button"
                                class="btn-icon h-8 w-8 text-muted-foreground hover:text-destructive max-sm:order-2"
                                :aria-label="`Delete the ${e.vendor} expense`"
                                @click="removing = e"
                            >
                                <Trash2 class="ic" />
                            </button>
                        </template>
                    </li>
                </ul>
                <p v-if="!rows.length" class="px-6 py-10 text-center text-sm text-muted-foreground">No expenses match.</p>
                <Pagination :page="expenses" noun="expenses" />
            </section>
        </template>

        <Modal v-model:open="formOpen" :title="current ? `Edit the ${current.vendor} expense` : 'Add an expense'">
            <form class="grid gap-4" @submit.prevent="save">
                <div class="grid gap-4 sm:grid-cols-2">
                    <Field label="Vendor" for="x-vendor" :error="form.errors.vendor"
                        ><input id="x-vendor" v-model="form.vendor" class="field" required placeholder="e.g. Staples"
                    /></Field>
                    <Field label="Date" for="x-date" :error="form.errors.date"
                        ><input id="x-date" v-model="form.date" type="date" class="field" required
                    /></Field>
                </div>
                <Field v-if="!current?.generated" label="Repeat" for="x-frequency" :error="form.errors.frequency">
                    <SelectField id="x-frequency" v-model="form.frequency">
                        <option value="">Does not repeat</option>
                        <option v-for="(label, key) in frequencies" :key="key" :value="key">{{ label }}</option>
                    </SelectField>
                    <p v-if="form.frequency" class="mt-1 text-sm text-muted-foreground">
                        Future entries follow the expense date. Each uses the same amount and tax, without a receipt. No money moves. Edit this
                        expense to change or stop repeats.
                    </p>
                </Field>
                <p v-else class="text-sm text-muted-foreground">Changes apply only to this entry. Manage the schedule under Expenses → Recurring.</p>
                <Field label="Category" for="x-category" :error="form.errors.category">
                    <SelectField id="x-category" v-model="form.category">
                        <option v-for="(label, key) in categories" :key="key" :value="key">{{ label }}</option>
                    </SelectField>
                </Field>
                <div class="grid gap-4 sm:grid-cols-3">
                    <Field label="Amount before tax" for="x-amount" :error="form.errors.amount"
                        ><input id="x-amount" v-model="form.amount" inputmode="decimal" class="field num" required placeholder="0.00"
                    /></Field>
                    <Field label="Tax paid" for="x-tax" optional :error="form.errors.tax_amount"
                        ><input id="x-tax" v-model="form.tax_amount" inputmode="decimal" class="field num" placeholder="0.00"
                    /></Field>
                    <Field label="Currency" for="x-currency" :error="form.errors.currency"
                        ><input id="x-currency" v-model="form.currency" class="field uppercase" required maxlength="3" autocomplete="off"
                    /></Field>
                </div>
                <Field label="Note" for="x-desc" optional hint="Shown on the invoice line if you bill it." :error="form.errors.description">
                    <input id="x-desc" v-model="form.description" class="field" maxlength="500" placeholder="e.g. Hotel for the Calgary shoot" />
                </Field>
                <label class="flex items-center gap-2 text-sm"
                    ><input v-model="form.billable" type="checkbox" class="check" data-test="expense-billable" />A client pays this back</label
                >
                <Field
                    v-if="form.billable"
                    label="Client"
                    for="x-client"
                    hint="It goes on their invoice at cost, before tax. The invoice adds its own tax."
                    :error="form.errors.client_id || form.errors.billable"
                >
                    <SelectField id="x-client" v-model="form.client_id">
                        <option :value="null" disabled>Pick a client</option>
                        <option v-for="c in clients" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </SelectField>
                </Field>
                <Field
                    label="Receipt"
                    for="x-receipt"
                    optional
                    :hint="`A photo or PDF, up to ${receiptMaxMb} MB. Only your team can open it.`"
                    :error="form.errors.receipt"
                >
                    <div v-if="current?.receipt && !form.remove_receipt && !form.receipt" class="mb-2 flex items-center gap-3 text-sm">
                        <a
                            :href="current.receipt.url"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex items-center gap-1 text-primary hover:underline"
                            ><Paperclip class="ic" />{{ current.receipt.name || 'Receipt' }}</a
                        >
                        <button type="button" class="text-muted-foreground hover:text-destructive" @click="form.remove_receipt = true">Remove</button>
                    </div>
                    <input id="x-receipt" type="file" class="field" :accept="receiptTypes.map((t) => '.' + t).join(',')" @change="onFile" />
                </Field>
                <p v-if="current?.invoice" class="text-sm text-muted-foreground">
                    Billed on {{ current.invoice.invoice_number }}. Changes here don’t change that invoice’s line.
                </p>
                <div class="flex justify-end gap-3">
                    <button type="button" class="btn-secondary" @click="editing = null">Cancel</button
                    ><button type="submit" class="btn-primary" :disabled="form.processing" data-test="save-expense">Save</button>
                </div>
            </form>
        </Modal>

        <Modal
            v-model:open="billOpen"
            :title="billing ? `Bill ${plural(billing.ids.length, 'expense')} to ${billing.client.name}` : ''"
            :description="billing ? `${formatMoney(billing.amount, billing.currency)} at cost, before tax. The invoice adds its tax.` : ''"
        >
            <form v-if="billing" class="grid gap-4" @submit.prevent="bill">
                <fieldset class="grid gap-2 text-sm">
                    <legend class="lbl">Put them on</legend>
                    <label class="flex items-center gap-2"
                        ><input v-model="billTo" type="radio" class="check" :value="null" data-test="bill-new" />A new draft invoice</label
                    >
                    <label v-for="d in draftsFor" :key="d.id" class="flex items-center gap-2"
                        ><input v-model="billTo" type="radio" class="check" :value="d.id" :data-test="`bill-draft-${d.id}`" />Draft
                        {{ d.invoice_number }} <span class="num text-muted-foreground">· {{ formatMoney(d.total, d.currency) }}</span></label
                    >
                </fieldset>
                <p v-if="billError" class="err" role="alert">{{ billError }}</p>
                <div class="flex justify-end gap-3">
                    <button type="button" class="btn-secondary" @click="billing = null">Cancel</button
                    ><button type="submit" class="btn-primary" :disabled="billBusy" data-test="bill-confirm">
                        {{ billTo ? 'Add to draft' : 'Create invoice' }}
                    </button>
                </div>
            </form>
        </Modal>

        <ConfirmDialog
            v-model:open="removingOpen"
            :title="`Delete the ${removing?.vendor} expense?`"
            :description="
                removing?.frequency
                    ? 'Future entries stop while this expense is in the trash. Restoring it resumes the schedule, including missed dates.'
                    : removing?.invoice
                      ? `It stays in the trash for 30 days. ${removing.invoice.invoice_number} keeps its line.`
                      : 'It stays in the trash for 30 days, with its receipt.'
            "
            confirm-label="Delete"
            @confirm="remove"
        />
    </AuthenticatedLayout>
</template>
