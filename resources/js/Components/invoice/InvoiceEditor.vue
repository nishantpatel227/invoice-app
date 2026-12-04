<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { ChevronDown, CircleAlert, Eye, Plus, Send, X, Check, LoaderCircle } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ClientPicker from './ClientPicker.vue';
import InvoicePaper from './InvoicePaper.vue';
import Modal from '@/Components/ui/Modal.vue';
import SelectField from '@/Components/ui/SelectField.vue';
import { formatMoney } from '@/lib/money';
import { addDays, formatDate, toISODate, today } from '@/lib/dates';
import { toast } from '@/lib/toast';

const props = defineProps({
    invoice: { type: Object, default: null },
    clients: { type: Array, required: true },
    user: Object,
    usedNumbers: { type: Array, default: () => [] },
    nextInvoiceNumber: String,
    clientId: { type: Number, default: null },
});

const isEdit = computed(() => !!props.invoice);
const isDraft = computed(() => !props.invoice || props.invoice.status === 'draft');

// ---- Payment terms and tax presets ----
const TERMS = [
    { value: '0', label: 'Due on receipt' },
    { value: '7', label: 'Net 7' },
    { value: '14', label: 'Net 14' },
    { value: '30', label: 'Net 30' },
    { value: 'custom', label: 'Custom date' },
];
const TAXES = [
    { value: '0', label: 'No tax', name: '' },
    { value: '5', label: 'GST 5%', name: 'GST 5%' },
    { value: '13', label: 'HST 13% (ON)', name: 'HST 13%' },
    { value: '15', label: 'HST 15% (Atlantic)', name: 'HST 15%' },
    { value: '12', label: 'GST + PST 12% (BC)', name: 'GST + PST 12%' },
    { value: '14.975', label: 'GST + QST 14.975%', name: 'GST + QST 14.975%' },
    { value: 'custom', label: 'Custom %', name: '' },
];

const blankItem = () => ({ id: null, description: '', quantity: 1, rate: '' });

function initialState() {
    const inv = props.invoice;
    if (!inv) {
        return {
            client_id: props.clientId,
            from_name: props.user?.name ?? '',
            invoice_number: props.nextInvoiceNumber,
            date: today(),
            due_date: toISODate(addDays(today(), 14)),
            payment_terms: 'Net 14',
            po_number: '',
            discount: 0,
            tax_percent: 0,
            shipping: 0,
            notes: 'Thank you for your business!',
            terms: '',
            status: 'draft',
            items: [blankItem()],
        };
    }
    return {
        client_id: inv.client_id,
        from_name: inv.from_name ?? '',
        invoice_number: inv.invoice_number,
        date: inv.date ?? today(),
        due_date: inv.due_date ?? '',
        payment_terms: inv.payment_terms ?? '',
        po_number: inv.po_number ?? '',
        discount: inv.discount ?? 0,
        tax_percent: inv.tax_percent ?? 0,
        shipping: inv.shipping ?? 0,
        notes: inv.notes ?? '',
        terms: inv.terms ?? '',
        status: inv.status,
        items: inv.items?.length ? inv.items.map((i) => ({ id: i.id, description: i.description, quantity: i.quantity, rate: i.rate })) : [blankItem()],
    };
}

const form = useForm(initialState());

// Terms select ↔ payment_terms text + due date
const termsChoice = ref(TERMS.find((t) => t.label === form.payment_terms)?.value ?? (form.due_date ? 'custom' : '14'));
watch([termsChoice, () => form.date], ([choice]) => {
    if (choice === 'custom') {
        form.payment_terms = 'Custom';
        return;
    }
    form.payment_terms = TERMS.find((t) => t.value === choice).label;
    form.due_date = toISODate(addDays(form.date || today(), Number(choice)));
});

// Tax select ↔ tax_percent
const taxChoice = ref(TAXES.find((t) => Number(t.value) === Number(form.tax_percent) && t.value !== 'custom')?.value ?? 'custom');
watch(taxChoice, (v) => {
    if (v !== 'custom') form.tax_percent = Number(v);
});

// ---- Totals ----
const num = (v) => Number(String(v ?? '').replace(/[^0-9.-]/g, '')) || 0;
const round = (n) => Math.round(n * 100) / 100;
const client = computed(() => props.clients.find((c) => c.id === form.client_id) ?? null);
const currency = computed(() => (/^[A-Za-z]{3}$/.test(client.value?.currency ?? '') ? client.value.currency.toUpperCase() : 'CAD'));
const totals = computed(() => {
    const subtotal = round(form.items.reduce((s, i) => s + num(i.quantity) * num(i.rate), 0));
    const discount = round((subtotal * num(form.discount)) / 100);
    const tax = round(((subtotal - discount) * num(form.tax_percent)) / 100);
    const shipping = round(num(form.shipping));
    const preset = TAXES.find((t) => t.value === taxChoice.value);
    return {
        subtotal, discount, tax, shipping,
        taxLabel: preset?.name || `Tax ${num(form.tax_percent)}%`,
        total: round(subtotal - discount + tax + shipping),
    };
});

// ---- Validation shown while typing ----
const duplicateNumber = computed(() => props.usedNumbers.some((n) => n?.toLowerCase() === form.invoice_number?.trim().toLowerCase()));
const dueBeforeIssue = computed(() => form.due_date && form.date && form.due_date < form.date);

// ---- Line items ----
const itemsEl = ref(null);
function addItem(focus = true) {
    form.items.push(blankItem());
    if (focus) nextTick(() => itemsEl.value?.querySelectorAll('textarea')[form.items.length - 1]?.focus());
}
function removeItem(index) {
    const [removed] = form.items.splice(index, 1);
    if (!form.items.length) form.items.push(blankItem());
    toast('Line removed', {
        type: 'info',
        description: removed.description ? `“${removed.description.slice(0, 40)}”` : '',
        action: { label: 'Undo', run: () => form.items.splice(index, 0, removed) },
        duration: 6000,
    });
}
function grow(e) {
    const el = e.target ?? e;
    el.style.height = 'auto';
    el.style.height = el.scrollHeight + 'px';
}
function regrowAll() {
    itemsEl.value?.querySelectorAll('textarea').forEach(grow);
}
let ro;
onMounted(() => {
    document.fonts?.ready.then(regrowAll);
    ro = new ResizeObserver(regrowAll);
    if (itemsEl.value) ro.observe(itemsEl.value);
    restoreLocalDraft();
});

// ---- Saving ----
const payload = (status) => ({
    ...form.data(),
    status: status ?? form.status,
    discount: num(form.discount),
    tax_percent: num(form.tax_percent),
    shipping: num(form.shipping),
    subtotal: totals.value.subtotal,
    total: totals.value.total,
    items: form.items
        .filter((i, idx) => i.description.trim() || num(i.rate) || form.items.length === 1 || idx === 0)
        .map((i) => ({ ...i, quantity: num(i.quantity), rate: num(i.rate), amount: round(num(i.quantity) * num(i.rate)) })),
});

const saveState = ref(isEdit.value ? 'saved' : 'new'); // new | dirty | saving | saved | error | local
const savedAt = ref(null);

function submit(status) {
    clearTimeout(autosaveTimer);
    form.transform(() => payload(status));
    const opts = {
        preserveScroll: true,
        onSuccess: () => localStorage.removeItem(LOCAL_KEY),
        onError: () => {
            toast('Check the highlighted fields', { type: 'error' });
            nextTick(() => document.querySelector('.field-err, [role=alert]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }));
        },
    };
    isEdit.value ? form.put(route('invoices.update', props.invoice.id), opts) : form.post(route('invoices.store'), opts);
}

// Drafts: saved to the server as you type (edit), or kept in this browser until the first save (new).
const LOCAL_KEY = 'invoflow-new-invoice';
let autosaveTimer;
let lastSaved = JSON.stringify(form.data());
watch(() => JSON.stringify(form.data()), (now) => {
    clearTimeout(autosaveTimer);
    if (now === lastSaved) return;
    saveState.value = 'dirty';
    autosaveTimer = setTimeout(autosave, 1200);
});

async function autosave() {
    if (!isEdit.value) {
        localStorage.setItem(LOCAL_KEY, JSON.stringify({ at: Date.now(), data: form.data() }));
        saveState.value = 'local';
        return;
    }
    if (!isDraft.value || !form.client_id || duplicateNumber.value) return;

    saveState.value = 'saving';
    try {
        const { data } = await axios.put(route('invoices.autosave', props.invoice.id), payload('draft'));
        // Lines added since the last save get their new ids (in order), so the next save updates them instead of adding copies
        const fresh = data.items.map((i) => i.id).filter((id) => !form.items.some((x) => x.id === id)).sort((x, y) => x - y);
        form.items.forEach((item) => {
            if (!item.id && (item.description.trim() || num(item.rate)) && fresh.length) item.id = fresh.shift();
        });
        lastSaved = JSON.stringify(form.data());
        form.clearErrors();
        savedAt.value = new Date(data.saved_at);
        saveState.value = 'saved';
    } catch (e) {
        saveState.value = 'error';
        if (e.response?.status === 422) form.setError(Object.fromEntries(Object.entries(e.response.data.errors).map(([k, v]) => [k, v[0]])));
    }
}

const restorable = ref(null);
function restoreLocalDraft() {
    if (isEdit.value) return;
    try {
        const saved = JSON.parse(localStorage.getItem(LOCAL_KEY) || 'null');
        if (saved && Date.now() - saved.at < 7 * 86400000 && saved.data?.items?.some((i) => i.description)) restorable.value = saved;
    } catch { /* ignore */ }
}
function restore() {
    Object.assign(form, { ...restorable.value.data, invoice_number: form.invoice_number, client_id: form.client_id ?? restorable.value.data.client_id });
    termsChoice.value = TERMS.find((t) => t.label === form.payment_terms)?.value ?? 'custom';
    restorable.value = null;
    nextTick(regrowAll);
}
function discardLocal() {
    localStorage.removeItem(LOCAL_KEY);
    restorable.value = null;
}

const saveLabel = computed(() => ({
    new: 'New draft · not saved yet',
    dirty: isEdit.value ? (isDraft.value ? 'Unsaved changes' : 'Unsaved changes · save to update') : 'New draft · not saved yet',
    saving: 'Saving…',
    saved: savedAt.value ? `Draft saved ${savedAt.value.toLocaleTimeString('en-CA', { hour: 'numeric', minute: '2-digit' })}` : isDraft.value ? 'Draft · saved automatically' : 'All changes saved',
    error: 'Couldn’t autosave · check the fields',
    local: 'Kept in this browser · save to keep it',
}[saveState.value]));

// Leaving with unsaved changes
function beforeUnload(e) {
    if (['dirty', 'error'].includes(saveState.value) && !(isEdit.value && isDraft.value)) {
        e.preventDefault();
        e.returnValue = '';
    }
}
onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onUnmounted(() => {
    window.removeEventListener('beforeunload', beforeUnload);
    clearTimeout(autosaveTimer);
    ro?.disconnect();
});

const preview = ref(false);
const paperInvoice = computed(() => ({ ...form.data(), terms_label: form.payment_terms }));
const clientAddress = computed(() => {
    const c = client.value;
    if (!c) return '';
    return [c.billing_address_line1, [c.billing_city, c.billing_state].filter(Boolean).join(', ')].filter(Boolean).join(' · ');
});
const title = computed(() => (isEdit.value ? `Edit ${props.invoice.invoice_number}` : 'New invoice'));
</script>

<template>
    <AuthenticatedLayout :title="title" :crumbs="[{ label: 'Invoices', href: route('invoices.index') }]" wide>
        <template #subtitle>
            <span class="inline-flex items-center gap-1.5">
                <LoaderCircle v-if="saveState === 'saving'" class="ic animate-spin" />
                <Check v-else-if="saveState === 'saved'" class="ic text-(--paid-fg)" />
                <CircleAlert v-else-if="saveState === 'error'" class="ic text-destructive" />
                {{ saveLabel }}
            </span>
        </template>
        <template #actions>
            <button type="button" class="btn-secondary xl:hidden" @click="preview = true"><Eye class="ic" />Preview</button>
            <button v-if="isDraft" type="button" class="btn-secondary hidden md:inline-flex" :disabled="form.processing" @click="submit('draft')">Save draft</button>
            <button v-if="isDraft" type="button" class="btn-primary hidden md:inline-flex" :disabled="form.processing" @click="submit('sent')"><Send class="ic" />Save &amp; mark sent</button>
            <button v-else type="button" class="btn-primary hidden md:inline-flex" :disabled="form.processing" @click="submit()"><Check class="ic" />Save changes</button>
        </template>

        <div v-if="restorable" class="rise mb-5 flex flex-wrap items-center gap-3 rounded-xl border border-border bg-primary-soft px-4 py-3 text-sm text-primary-soft-foreground">
            <span class="flex-1">You have an unsaved invoice from {{ new Date(restorable.at).toLocaleString('en-CA', { dateStyle: 'medium', timeStyle: 'short' }) }}.</span>
            <button type="button" class="btn-secondary btn-sm" @click="discardLocal">Discard</button>
            <button type="button" class="btn-primary btn-sm" @click="restore">Restore it</button>
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,440px)]">
            <form class="grid content-start gap-5" novalidate @submit.prevent="submit()">
                <!-- Bill to -->
                <section class="panel rise" style="--i: 1" aria-labelledby="h-bill">
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <h3 id="h-bill" class="text-lg font-semibold">Bill to</h3>
                        <Link v-if="client" :href="route('clients.edit', client.id)" class="text-sm font-medium text-primary hover:underline">Edit client</Link>
                    </div>
                    <div v-if="!clients.length" class="soft-brand rounded-lg p-4 text-sm">
                        You have no clients yet. <Link :href="route('clients.create', { return: 'invoice' })" class="font-medium text-primary underline">Add your first client</Link> and you'll come straight back here.
                    </div>
                    <template v-else>
                        <ClientPicker v-model="form.client_id" :clients="clients" :invalid="!!form.errors.client_id" />
                        <p v-if="form.errors.client_id" class="err" role="alert">{{ form.errors.client_id }}</p>
                        <dl v-if="client" class="mt-4 grid gap-x-6 gap-y-3 rounded-lg bg-muted/60 p-4 text-sm sm:grid-cols-3">
                            <div class="min-w-0"><dt class="text-xs text-muted-foreground">Email</dt><dd class="truncate">{{ client.email || '—' }}</dd></div>
                            <div class="min-w-0"><dt class="text-xs text-muted-foreground">Address</dt><dd class="truncate">{{ clientAddress || '—' }}</dd></div>
                            <div><dt class="text-xs text-muted-foreground">Currency</dt><dd>{{ currency }}</dd></div>
                        </dl>
                    </template>
                </section>

                <!-- Details -->
                <section class="panel rise" style="--i: 2" aria-labelledby="h-det">
                    <h3 id="h-det" class="mb-4 text-lg font-semibold">Details</h3>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label for="e-num" class="lbl">Invoice number</label>
                            <input id="e-num" v-model="form.invoice_number" class="field num" :class="(duplicateNumber || form.errors.invoice_number) && 'field-err'" />
                            <p v-if="duplicateNumber" class="err flex items-center gap-1.5" role="alert"><CircleAlert class="ic" />You already have this number.</p>
                            <p v-else-if="form.errors.invoice_number" class="err" role="alert">{{ form.errors.invoice_number }}</p>
                        </div>
                        <div>
                            <label for="e-date" class="lbl">Issue date</label>
                            <input id="e-date" v-model="form.date" type="date" class="field" :class="form.errors.date && 'field-err'" />
                            <p v-if="form.errors.date" class="err">{{ form.errors.date }}</p>
                        </div>
                        <div>
                            <label for="e-terms" class="lbl">Payment terms</label>
                            <SelectField id="e-terms" v-model="termsChoice"><option v-for="t in TERMS" :key="t.value" :value="t.value">{{ t.label }}</option></SelectField>
                        </div>
                        <div>
                            <label :for="termsChoice === 'custom' ? 'e-due' : undefined" class="lbl">Due date</label>
                            <input v-if="termsChoice === 'custom'" id="e-due" v-model="form.due_date" type="date" class="field" :class="(dueBeforeIssue || form.errors.due_date) && 'field-err'" />
                            <div v-else class="flex h-[38px] items-center text-sm font-medium">{{ formatDate(form.due_date) }}</div>
                            <p v-if="dueBeforeIssue" class="err" role="alert">Due date can't be before the issue date.</p>
                            <p v-else-if="form.errors.due_date" class="err">{{ form.errors.due_date }}</p>
                        </div>
                    </div>
                    <details class="group mt-4" :open="!!form.po_number || undefined">
                        <summary class="flex w-max cursor-pointer list-none items-center gap-1.5 text-sm font-medium text-muted-foreground hover:text-foreground"><ChevronDown class="ic transition-transform group-open:rotate-180" />More options</summary>
                        <div class="mt-3 grid gap-4 sm:grid-cols-2">
                            <div><label for="e-po" class="lbl">PO number <span class="font-normal text-muted-foreground">(optional)</span></label><input id="e-po" v-model="form.po_number" class="field" placeholder="e.g. PO-4471" /></div>
                            <div><label for="e-from" class="lbl">From</label><input id="e-from" v-model="form.from_name" class="field" /></div>
                        </div>
                    </details>
                </section>

                <!-- Line items -->
                <section class="panel rise" style="--i: 3" aria-labelledby="h-items">
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <h3 id="h-items" class="text-lg font-semibold">Line items</h3>
                        <span class="hidden text-xs text-muted-foreground md:inline">Enter in Rate adds a line</span>
                    </div>
                    <div class="hidden grid-cols-[minmax(0,1fr)_80px_120px_110px_36px] gap-3 border-b border-border pb-2 text-xs font-medium text-muted-foreground md:grid">
                        <span>Description</span><span class="text-right">Qty</span><span class="text-right">Rate</span><span class="text-right">Amount</span><span></span>
                    </div>
                    <div ref="itemsEl" class="divide-y divide-border">
                        <div v-for="(item, i) in form.items" :key="i" class="grid grid-cols-[1fr_1fr_1fr_36px] items-start gap-x-3 gap-y-2 py-3 md:grid-cols-[minmax(0,1fr)_80px_120px_110px_36px]">
                            <div class="col-span-3 md:col-span-1">
                                <textarea v-model="item.description" rows="1" class="field resize-none overflow-hidden" :class="form.errors[`items.${i}.description`] && 'field-err'" placeholder="What did you do?" :aria-label="`Line ${i + 1} description`" @input="grow"></textarea>
                                <p v-if="form.errors[`items.${i}.description`]" class="err">Add a description.</p>
                            </div>
                            <button type="button" class="btn-icon col-start-4 row-start-1 md:hidden" :aria-label="`Remove line ${i + 1}`" @click="removeItem(i)"><X class="ic" /></button>
                            <div><span class="mb-1 block text-xs text-muted-foreground md:hidden">Qty</span><input v-model="item.quantity" inputmode="decimal" class="field num text-right" :aria-label="`Line ${i + 1} quantity`" /></div>
                            <div><span class="mb-1 block text-xs text-muted-foreground md:hidden">Rate</span><input v-model="item.rate" inputmode="decimal" class="field num text-right" placeholder="0.00" :aria-label="`Line ${i + 1} rate`" @keydown.enter.prevent="i === form.items.length - 1 ? addItem() : null" /></div>
                            <div class="text-right"><span class="mb-1 block text-xs text-muted-foreground md:hidden">Amount</span><span class="num flex h-[38px] items-center justify-end text-sm font-medium whitespace-nowrap">{{ formatMoney(num(item.quantity) * num(item.rate), currency) }}</span></div>
                            <button type="button" class="btn-icon hidden md:inline-flex" :aria-label="`Remove line ${i + 1}`" @click="removeItem(i)"><X class="ic" /></button>
                        </div>
                    </div>
                    <p v-if="form.errors.items" class="err">{{ form.errors.items }}</p>
                    <button type="button" class="btn-ghost mt-3 text-primary" @click="addItem()"><Plus class="ic" />Add line</button>
                </section>

                <!-- Notes and totals -->
                <section class="panel rise grid gap-6 md:grid-cols-[minmax(0,1fr)_minmax(0,300px)]" style="--i: 4" aria-label="Notes and totals">
                    <div class="grid content-start gap-4">
                        <div><label for="e-notes" class="lbl">Notes <span class="font-normal text-muted-foreground">(shown to client)</span></label><textarea id="e-notes" v-model="form.notes" rows="3" class="field"></textarea></div>
                        <div><label for="e-tt" class="lbl">Terms</label><textarea id="e-tt" v-model="form.terms" rows="2" class="field" placeholder="e.g. Payment by e-transfer to you@example.com"></textarea></div>
                    </div>
                    <div class="grid content-start gap-3 text-sm">
                        <div class="flex items-center justify-between"><span class="text-muted-foreground">Subtotal</span><span class="num font-medium">{{ formatMoney(totals.subtotal, currency) }}</span></div>
                        <div class="flex items-center justify-between gap-3"><label for="e-disc" class="text-muted-foreground">Discount</label><div class="relative w-28"><input id="e-disc" v-model="form.discount" inputmode="decimal" class="field num pr-7 text-right" /><span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-muted-foreground">%</span></div></div>
                        <div class="flex items-center justify-between gap-3"><label for="e-tax" class="text-muted-foreground">Tax</label><SelectField id="e-tax" v-model="taxChoice" class="w-44"><option v-for="t in TAXES" :key="t.value" :value="t.value">{{ t.label }}</option></SelectField></div>
                        <div v-if="taxChoice === 'custom'" class="flex items-center justify-between gap-3"><label for="e-taxc" class="text-muted-foreground">Tax rate</label><div class="relative w-28"><input id="e-taxc" v-model="form.tax_percent" inputmode="decimal" class="field num pr-7 text-right" /><span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-muted-foreground">%</span></div></div>
                        <div class="flex items-center justify-between text-xs text-muted-foreground"><span>{{ totals.tax ? totals.taxLabel : 'Tax amount' }}</span><span class="num">{{ formatMoney(totals.tax, currency) }}</span></div>
                        <div class="flex items-center justify-between gap-3"><label for="e-ship" class="text-muted-foreground">Shipping</label><input id="e-ship" v-model="form.shipping" inputmode="decimal" class="field num w-28 text-right" /></div>
                        <div class="mt-1 flex items-end justify-between border-t border-border pt-3">
                            <span class="font-semibold">Total</span>
                            <span class="text-right"><span class="num block text-2xl font-semibold tracking-tight">{{ formatMoney(totals.total, currency) }}</span><span class="text-xs text-muted-foreground">{{ currency }}</span></span>
                        </div>
                    </div>
                </section>
            </form>

            <!-- Live preview (wide screens) -->
            <aside class="rise hidden xl:block" style="--i: 2" aria-label="Live preview">
                <div class="sticky top-0">
                    <div class="mb-3 flex items-center justify-between"><span class="text-sm font-medium">Live preview</span><span class="text-xs text-muted-foreground">What your client sees</span></div>
                    <InvoicePaper :invoice="paperInvoice" :client="client" :totals="totals" :currency="currency" />
                </div>
            </aside>
        </div>

        <div class="h-20 md:hidden" aria-hidden="true"></div>

        <!-- Phone: total + save above the tab bar -->
        <div class="fixed inset-x-3 bottom-[84px] z-20 flex items-center gap-3 rounded-2xl border border-border bg-card px-4 py-2.5 md:hidden" style="box-shadow: var(--shadow-lg)">
            <button type="button" class="min-w-0 flex-1 text-left" @click="preview = true">
                <span class="block text-xs text-muted-foreground">Total · tap to preview</span>
                <span class="num block truncate text-lg font-semibold">{{ formatMoney(totals.total, currency) }}</span>
            </button>
            <button v-if="isDraft" type="button" class="btn-secondary btn-sm" :disabled="form.processing" @click="submit('draft')">Save</button>
            <button type="button" class="btn-primary btn-sm" :disabled="form.processing" @click="submit(isDraft ? 'sent' : undefined)"><Send v-if="isDraft" class="ic" />{{ isDraft ? 'Mark sent' : 'Save' }}</button>
        </div>

        <Modal v-model:open="preview" title="Preview" description="What your client sees" size="max-w-2xl">
            <InvoicePaper :invoice="paperInvoice" :client="client" :totals="totals" :currency="currency" />
        </Modal>
    </AuthenticatedLayout>
</template>
