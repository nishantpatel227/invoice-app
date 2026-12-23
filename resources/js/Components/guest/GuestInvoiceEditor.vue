<script setup lang="ts">
// The free invoice editor (no account needed): form, live preview and PDF download.
// Used on the home page.
import InvoicePaper from '@/Components/invoice/InvoicePaper.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import {
    dataUrlToFile,
    fileToDataUrl,
    GUEST_HISTORY_LIMIT,
    type GuestInvoiceEntry,
    loadGuestHistory,
    loadGuestLogo,
    newEntryId,
    nextInvoiceNumber,
    saveGuestHistory,
    saveGuestLogo,
    type SaveResult,
} from '@/lib/guestHistory';
import { currencyForLocale, currencySymbol, formatMoney, usesCanadianTax } from '@/lib/money';
import { quantityLabels } from '@/lib/status';
import { calculateTotals } from '@/lib/totals';
import { login, register } from '@/routes';
import { download } from '@/routes/guest-invoice';
import type { LineItem, TaxCodes } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { CircleCheck, Copy, Download, FilePlus, History, Plus, Trash2 } from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps<{ taxCodes: TaxCodes }>();
const today = new Intl.DateTimeFormat('sv-SE', { year: 'numeric', month: '2-digit', day: '2-digit' }).format();
let nextItemKey = 0;
const newItem = (): LineItem & { key: number } => ({ key: nextItemKey++, description: '', quantity: 1, rate: '', tax_code: null });
const blankForm = () => ({
    from_name: '',
    from_address: '',
    tax_number: '',
    to_name: '',
    to_address: '',
    ship_to: '',
    invoice_number: 'INV-001',
    po_number: '',
    date: today,
    payment_terms: '',
    due_date: '',
    currency: currencyForLocale(typeof navigator === 'undefined' ? null : navigator.language),
    discount: 0 as number | string,
    discount_type: 'percent' as 'percent' | 'amount',
    amount_paid: 0 as number | string,
    shipping: 0,
    tax_percent: 0,
    tax_name: '',
    quantity_label: 'qty',
    notes: '',
    terms: '',
    items: [newItem()],
});
type GuestForm = ReturnType<typeof blankForm>;
type GuestEntry = GuestInvoiceEntry<GuestForm>;
/** The form as it is stored: line items without the keys the editor uses for v-for. */
const stored = (f: GuestForm) => ({
    ...f,
    items: f.items.map((item) => {
        const copy: Partial<typeof item> = { ...item };
        delete copy.key;
        return copy;
    }),
});
const sameForm = (a: object, b: object) => JSON.stringify(a) === JSON.stringify(b);
const withKeys = (f: GuestForm): GuestForm => {
    const items = (f.items ?? []).map((item) => ({ ...newItem(), ...item, key: nextItemKey++ }));
    return { ...blankForm(), ...f, items: items.length ? items : [newItem()] };
};
const form = ref(blankForm());
/** The logo as a data: URL, kept once in this browser for every invoice and shown in the preview. */
const logoUrl = ref('');
const logoInput = ref<HTMLInputElement | null>(null);
const busy = ref(false);
const signupPrompt = ref<HTMLDialogElement | null>(null);
const page = usePage();
const error = ref('');
const invoiceTax = ref('none');
const showOverrides = ref(false);
/** Optional fields most service businesses don't need: PO number and ship to. */
const moreFields = ref(false);
const customTerms = ref(false);

/** Payment terms the visitor can pick; picking one sets the due date from the issue date. */
const paymentTerms: Record<string, number> = { 'Due on receipt': 0, 'Net 7': 7, 'Net 15': 15, 'Net 30': 30, 'Net 60': 60 };
function addDays(date: string, days: number): string {
    const [y, m, d] = date.split('-').map(Number);
    if (!y || !m || !d) return '';
    const due = new Date(Date.UTC(y, m - 1, d + days));
    return due.toISOString().slice(0, 10);
}
function applyTerms() {
    const days = paymentTerms[form.value.payment_terms];
    if (!customTerms.value && days !== undefined && form.value.date) form.value.due_date = addDays(form.value.date, days);
}
watch(() => form.value.date, applyTerms);
/** A due date picked by hand: the terms follow it (or go back to None), so the two never disagree. */
function dueChanged(due: string) {
    form.value.due_date = due;
    if (customTerms.value) return;
    const match = Object.entries(paymentTerms).find(([, days]) => addDays(form.value.date, days) === form.value.due_date);
    form.value.payment_terms = match?.[0] ?? '';
}
// The iPhone date picker ignores min, so say so
const dueBeforeIssue = computed(() => !!form.value.due_date && !!form.value.date && form.value.due_date < form.value.date);
const termsChoice = computed({
    get: () => (customTerms.value ? 'custom' : form.value.payment_terms),
    set: (choice: string) => {
        customTerms.value = choice === 'custom';
        form.value.payment_terms = customTerms.value ? '' : choice;
        applyTerms();
    },
});

// The visitor's invoices live only in this browser. The one open in the editor is saved as
// they type; a new invoice is only kept once something has been typed into it.
const history = ref(loadGuestHistory<GuestForm>());
const currentId = ref<string | null>(history.value.currentId);
/** A new, unsaved invoice as it started, to tell whether anything has been typed yet. */
let startingPoint = '';
const historyNotice = ref('');
const logoNotice = ref('');
const showHistory = ref(false);
const confirmDelete = ref<GuestEntry | null>(null);
const historyFull = computed(() => history.value.invoices.length >= GUEST_HISTORY_LIMIT);

function show(f: GuestForm, tax: string) {
    form.value = withKeys(f);
    invoiceTax.value = tax;
    showOverrides.value = form.value.items.some((item) => item.tax_code !== null);
    moreFields.value = Boolean(form.value.ship_to || form.value.po_number);
    customTerms.value = Boolean(form.value.payment_terms) && !(form.value.payment_terms in paymentTerms);
    error.value = '';
}

function noticeFor(result: SaveResult): string {
    if (result === 'full') return 'Your browser is out of space, so recent changes aren’t saved. Delete an old invoice or download this one.';
    if (result === 'failed') return 'This browser isn’t letting us save your invoices. Download each one before you leave.';
    return '';
}

function writeHistory() {
    historyNotice.value = noticeFor(saveGuestHistory({ invoices: history.value.invoices, currentId: currentId.value }));
}

/** Save the open invoice into the history now (if there's anything to save). */
function saveCurrent() {
    window.clearTimeout(saveTimer);
    const current = history.value.invoices.find((entry) => entry.id === currentId.value);
    const data = stored(form.value);

    if (current) {
        if (sameForm(current.form, data) && current.invoiceTax === invoiceTax.value) return;
    } else {
        if (JSON.stringify([data, invoiceTax.value]) === startingPoint) return;
        if (historyFull.value) {
            historyNotice.value = `You have ${GUEST_HISTORY_LIMIT} invoices in this browser, the most it keeps. Delete one to save this invoice.`;
            return;
        }
        currentId.value = newEntryId();
    }

    const entry: GuestEntry = { id: currentId.value!, updatedAt: new Date().toISOString(), invoiceTax: invoiceTax.value, form: data as GuestForm };
    history.value.invoices = [entry, ...history.value.invoices.filter((other) => other.id !== entry.id)];
    writeHistory();
}

/** Start a new invoice with the next number and the visitor's business details. */
function startNew(from: GuestForm = form.value, tax = invoiceTax.value) {
    const fresh = blankForm();
    const copied: GuestForm = {
        ...fresh,
        from_name: from.from_name,
        from_address: from.from_address,
        tax_number: from.tax_number,
        currency: from.currency || fresh.currency,
        terms: from.terms,
        invoice_number: nextInvoiceNumber(
            from.invoice_number || fresh.invoice_number,
            history.value.invoices.map((entry) => entry.form.invoice_number),
        ),
    };
    if (!history.value.invoices.length) copied.invoice_number = from.invoice_number || fresh.invoice_number;

    currentId.value = null;
    show(copied, tax);
    startingPoint = JSON.stringify([stored(form.value), invoiceTax.value]);
    writeHistory();
}

function newInvoice() {
    saveCurrent();
    startNew();
    document.getElementById('guest-invoice-form')?.scrollIntoView({ block: 'start' });
}

function openInvoice(entry: GuestEntry) {
    saveCurrent();
    currentId.value = entry.id;
    show(entry.form, entry.invoiceTax);
    writeHistory();
    showHistory.value = false;
    document.getElementById('guest-invoice-form')?.scrollIntoView({ block: 'start' });
}

/** A copy with the next number, dated today and not yet paid. */
function duplicateInvoice(entry: GuestEntry) {
    saveCurrent();
    if (historyFull.value) {
        historyNotice.value = `You have ${GUEST_HISTORY_LIMIT} invoices in this browser, the most it keeps. Delete one to make a copy.`;
        return;
    }

    currentId.value = null;
    show(
        {
            ...entry.form,
            invoice_number: nextInvoiceNumber(
                entry.form.invoice_number,
                history.value.invoices.map((other) => other.form.invoice_number),
            ),
            date: today,
            due_date: '',
            amount_paid: 0,
        },
        entry.invoiceTax,
    );
    applyTerms();
    startingPoint = '';
    saveCurrent();
    showHistory.value = false;
}

function deleteInvoice(entry: GuestEntry) {
    saveCurrent();
    history.value.invoices = history.value.invoices.filter((other) => other.id !== entry.id);
    if (entry.id === currentId.value) {
        startNew(entry.form, entry.invoiceTax);
    } else {
        writeHistory();
    }
}

// Pick up where the visitor left off.
const open = history.value.invoices.find((entry) => entry.id === currentId.value);
logoUrl.value = loadGuestLogo() ?? '';
if (open) {
    show(open.form, open.invoiceTax);
} else if (history.value.invoices.length) {
    startNew(history.value.invoices[0].form, history.value.invoices[0].invoiceTax);
} else {
    startingPoint = JSON.stringify([stored(form.value), invoiceTax.value]);
}

let saveTimer: number | undefined;
watch(
    [form, invoiceTax],
    () => {
        window.clearTimeout(saveTimer);
        saveTimer = window.setTimeout(saveCurrent, 400);
    },
    { deep: true },
);
watch(logoUrl, (logo) => {
    const result = saveGuestLogo(logo || null);
    logoNotice.value = result === 'saved' ? '' : 'Your browser is out of space, so the logo won’t be remembered next time.';
});
onUnmounted(() => window.clearTimeout(saveTimer));

function entryTotal(entry: GuestEntry) {
    const f = entry.form;
    return calculateTotals(
        f.items.map((item) => ({ ...item, tax_code: item.tax_code ?? entry.invoiceTax })),
        { discount: f.discount, discountType: f.discount_type, shipping: f.shipping, taxPercent: f.tax_percent, taxName: f.tax_name },
        props.taxCodes,
    ).total;
}
const formatDate = (date: string) =>
    date ? new Intl.DateTimeFormat('en-CA', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' }).format(new Date(date)) : '';

// On phones the Download bar is pinned to the bottom of the screen, but only while
// the editor is on screen, not over the rest of the home page.
const root = ref<HTMLElement | null>(null);
const editorInView = ref(true);
let observer: IntersectionObserver | undefined;
onMounted(() => {
    if (!root.value || typeof IntersectionObserver === 'undefined') return;
    observer = new IntersectionObserver(([entry]) => (editorInView.value = entry.isIntersecting));
    observer.observe(root.value);
});
onUnmounted(() => observer?.disconnect());

// Number boxes (and the iPhone keypad) let you type past max: hold each line to the limits the server checks
watch(
    () => form.value.items.map((i) => [i.quantity, i.rate]),
    () =>
        form.value.items.forEach((i) => {
            if (Number(i.quantity) > 100000) i.quantity = 100000;
            if (Number(i.rate) > 1000000) i.rate = 1000000;
        }),
);
const items = computed(() =>
    form.value.items.map(({ description, quantity, rate, tax_code }) => ({
        description,
        quantity,
        rate,
        tax_code: tax_code ?? invoiceTax.value,
    })),
);
const taxes = computed(() =>
    calculateTotals(
        items.value,
        {
            discount: form.value.discount,
            discountType: form.value.discount_type,
            shipping: form.value.shipping,
            taxPercent: form.value.tax_percent,
            taxName: form.value.tax_name,
        },
        props.taxCodes,
    ),
);
// Canadian rates only for invoices in CAD; otherwise no tax, or a custom name and rate (VAT, sales tax…)
const canadian = computed(() => usesCanadianTax(form.value.currency));
const availableTaxes = computed(() =>
    canadian.value ? props.taxCodes : Object.fromEntries(Object.entries(props.taxCodes).filter(([code]) => ['none', 'custom'].includes(code))),
);
const taxNumberLabel = computed(() => (canadian.value ? 'GST/HST number' : 'Tax number'));
// Switching away from CAD drops the Canadian rates already picked
watch(canadian, (isCanadian) => {
    if (isCanadian) return;
    const keep = (code: string | null | undefined) => (code && code in availableTaxes.value ? code : null);
    if (!(invoiceTax.value in availableTaxes.value)) invoiceTax.value = 'none';
    form.value.items.forEach((item) => (item.tax_code = keep(item.tax_code)));
});
const business = computed(() => ({
    name: form.value.from_name,
    address: form.value.from_address.split(/\r?\n/).filter(Boolean),
    tax_number: form.value.tax_number,
    tax_label: canadian.value ? 'GST/HST' : 'Tax no.',
    logo_url: logoUrl.value,
}));
// The amount already paid shows on the PDF as a payment, with the balance due below it.
const payments = computed(() => {
    const paid = Number(form.value.amount_paid) || 0;
    return paid > 0 ? [{ amount: paid, paid_at: null }] : [];
});
const overpaid = computed(() => (Number(form.value.amount_paid) || 0) > taxes.value.total);
const customTax = computed(() => items.value.some((item) => item.tax_code === 'custom'));

async function addItem() {
    if (form.value.items.length >= 30) return;

    const item = newItem();
    form.value.items.push(item);
    await nextTick();
    document.getElementById(`guest-item-${item.key}`)?.focus();
}

async function selectLogo(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;

    logoUrl.value = '';
    error.value = '';

    if (!file) return;
    if (!['image/png', 'image/jpeg'].includes(file.type) || file.size > 500 * 1024) {
        input.value = '';
        error.value = 'Choose a PNG or JPEG logo up to 500 KB.';
        return;
    }

    logoUrl.value = await fileToDataUrl(file);
}

function removeLogo() {
    logoUrl.value = '';
    if (logoInput.value) logoInput.value.value = '';
}

async function downloadPdf() {
    if (overpaid.value) {
        error.value = 'The amount paid can’t be more than the invoice total.';
        return;
    }
    if (dueBeforeIssue.value) {
        error.value = 'The due date can’t be before the issue date.';
        return;
    }

    busy.value = true;
    error.value = '';

    try {
        const response = await axios.postForm<Blob>(
            download().url,
            {
                ...form.value,
                items: items.value,
                ...(logoUrl.value ? { logo: dataUrlToFile(logoUrl.value) } : {}),
            },
            { responseType: 'blob', headers: { Accept: 'application/json' } },
        );

        if (response.data.type !== 'application/pdf') {
            error.value = 'The server did not return a PDF. Please try again.';
            return;
        }

        const url = URL.createObjectURL(response.data);
        const link = document.createElement('a');
        link.href = url;
        link.download = `invoice-${form.value.invoice_number.replace(/[^A-Za-z0-9_-]+/g, '-')}.pdf`;
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);

        if (!page.props.auth.user) signupPrompt.value?.showModal();
    } catch (failure) {
        error.value = 'The PDF could not be downloaded. Please try again.';
        if (axios.isAxiosError(failure) && failure.response?.status === 429) {
            error.value = 'Too many downloads. Wait a minute and try again.';
        } else if (axios.isAxiosError<Blob>(failure) && failure.response?.status === 422) {
            const validation = await new Response(failure.response.data).json().catch(() => null);
            error.value = validation?.message ?? error.value;
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div ref="root" class="guest-editor">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 id="create-invoice" class="text-2xl font-semibold tracking-tight sm:text-3xl">Create your invoice</h2>
                <p class="mt-2 text-sm text-muted-foreground">Fill in your details. The preview updates as you type.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button
                    v-if="history.invoices.length"
                    class="btn-secondary"
                    type="button"
                    :aria-expanded="showHistory"
                    aria-controls="guest-history"
                    @click="showHistory = !showHistory"
                >
                    <History class="ic" aria-hidden="true" />Your invoices ({{ history.invoices.length }})
                </button>
                <button class="btn-secondary" type="button" @click="newInvoice"><FilePlus class="ic" aria-hidden="true" />New invoice</button>
            </div>
        </div>
        <p v-if="historyNotice || logoNotice" role="status" class="panel mb-5 p-3 text-sm text-muted-foreground">
            {{ historyNotice || logoNotice }}
        </p>

        <section
            v-if="showHistory && history.invoices.length"
            id="guest-history"
            class="panel mb-6 p-4 sm:p-6"
            aria-labelledby="guest-history-heading"
        >
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h3 id="guest-history-heading" class="text-lg font-semibold">Your invoices</h3>
                <p class="text-xs text-muted-foreground">
                    Saved in this browser only, up to {{ GUEST_HISTORY_LIMIT }}. Clearing your browser data removes them.
                </p>
            </div>
            <ul class="divide-y divide-border">
                <li v-for="entry in history.invoices" :key="entry.id" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                    <button type="button" class="min-w-0 flex-1 text-left" @click="openInvoice(entry)">
                        <span class="block truncate font-medium"
                            >{{ entry.form.invoice_number || 'No number'
                            }}<span v-if="entry.form.to_name" class="font-normal text-muted-foreground"> · {{ entry.form.to_name }}</span></span
                        >
                        <span class="block text-xs text-muted-foreground">
                            {{ formatDate(entry.form.date) }}<template v-if="entry.id === currentId"> · Open now</template>
                        </span>
                    </button>
                    <span class="num text-sm font-medium">{{ formatMoney(entryTotal(entry), entry.form.currency) }}</span>
                    <div class="flex gap-1">
                        <button
                            type="button"
                            class="btn-icon"
                            :disabled="historyFull"
                            :aria-label="`Duplicate ${entry.form.invoice_number}`"
                            :title="historyFull ? `Delete an invoice first: this browser keeps up to ${GUEST_HISTORY_LIMIT}` : 'Duplicate'"
                            @click="duplicateInvoice(entry)"
                        >
                            <Copy class="ic" aria-hidden="true" />
                        </button>
                        <button
                            type="button"
                            class="btn-icon"
                            :aria-label="`Delete ${entry.form.invoice_number}`"
                            title="Delete"
                            @click="confirmDelete = entry"
                        >
                            <Trash2 class="ic" aria-hidden="true" />
                        </button>
                    </div>
                </li>
            </ul>
        </section>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)]">
            <form id="guest-invoice-form" class="min-w-0 space-y-5" @submit.prevent="downloadPdf">
                <section class="panel p-4 sm:p-6" aria-labelledby="guest-details">
                    <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                        <h2 id="guest-details" class="text-lg font-semibold">Invoice details</h2>
                        <p class="text-xs text-muted-foreground">Fields marked * are required.</p>
                    </div>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <fieldset class="min-w-0 space-y-3">
                            <legend class="mb-2 text-sm font-semibold">From</legend>
                            <label class="block text-sm"
                                >Business name *<input
                                    id="guest-from-name"
                                    v-model="form.from_name"
                                    class="field mt-1"
                                    required
                                    maxlength="160"
                                    autocomplete="section-sender organization"
                            /></label>
                            <label class="block text-sm"
                                >Business address<textarea
                                    v-model="form.from_address"
                                    class="field mt-1"
                                    rows="2"
                                    maxlength="500"
                                    autocomplete="section-sender street-address"
                                />
                            </label>
                            <label class="block text-sm"
                                >{{ taxNumberLabel }}<input v-model="form.tax_number" class="field mt-1" maxlength="60"
                            /></label>
                            <label class="block text-sm"
                                >Logo <span class="text-xs text-muted-foreground">PNG or JPEG, up to 500 KB</span
                                ><input ref="logoInput" type="file" accept="image/png,image/jpeg" class="field mt-1" @change="selectLogo"
                            /></label>
                            <div v-if="logoUrl" class="flex items-center gap-3 text-sm">
                                <img :src="logoUrl" alt="Your logo" class="h-10 w-auto max-w-32 rounded border border-border object-contain" />
                                <button class="btn-ghost" type="button" @click="removeLogo">Remove logo</button>
                            </div>
                        </fieldset>
                        <fieldset class="min-w-0 space-y-3">
                            <legend class="mb-2 text-sm font-semibold">Bill to</legend>
                            <label class="block text-sm"
                                >Client name *<input
                                    id="guest-to-name"
                                    v-model="form.to_name"
                                    class="field mt-1"
                                    required
                                    maxlength="160"
                                    autocomplete="section-client organization"
                            /></label>
                            <label class="block text-sm"
                                >Billing address<textarea
                                    v-model="form.to_address"
                                    class="field mt-1"
                                    rows="2"
                                    maxlength="500"
                                    autocomplete="section-client billing street-address"
                                />
                            </label>
                        </fieldset>
                    </div>
                    <div class="mt-5 grid grid-cols-2 gap-3 border-t border-border pt-5">
                        <label class="min-w-0 text-sm"
                            >Invoice number *<input id="guest-number" v-model="form.invoice_number" class="field mt-1" required maxlength="60"
                        /></label>
                        <label class="min-w-0 text-sm"
                            >Currency *<input
                                :value="form.currency"
                                class="field mt-1 uppercase"
                                required
                                pattern="[A-Z]{3}"
                                maxlength="3"
                                @input="form.currency = ($event.target as HTMLInputElement).value.toUpperCase()"
                        /></label>
                        <label class="min-w-0 text-sm"
                            >Issue date *<input
                                id="guest-date"
                                v-model="form.date"
                                type="date"
                                class="field mt-1"
                                required
                                @change="form.date = ($event.target as HTMLInputElement).value"
                        /></label>
                        <label class="min-w-0 text-sm"
                            >Payment terms<select id="guest-terms" v-model="termsChoice" class="field mt-1">
                                <option value="">None</option>
                                <option v-for="label in Object.keys(paymentTerms)" :key="label" :value="label">{{ label }}</option>
                                <option value="custom">Custom…</option>
                            </select></label
                        >
                        <label class="min-w-0 text-sm"
                            >Due date<input
                                id="guest-due"
                                v-model="form.due_date"
                                type="date"
                                class="field mt-1"
                                :class="dueBeforeIssue && 'field-err'"
                                :min="form.date"
                                @change="dueChanged(($event.target as HTMLInputElement).value)"
                            />
                            <span v-if="dueBeforeIssue" class="err block" role="alert">Can't be before the issue date.</span></label
                        >
                        <label v-if="customTerms" class="col-span-2 min-w-0 text-sm"
                            >Custom terms<input v-model="form.payment_terms" class="field mt-1" maxlength="60" placeholder="e.g. 50% upfront"
                        /></label>
                    </div>
                    <button
                        type="button"
                        class="mt-4 text-sm font-medium text-primary hover:underline"
                        :aria-expanded="moreFields"
                        aria-controls="guest-more-fields"
                        @click="moreFields = !moreFields"
                    >
                        {{ moreFields ? 'Fewer fields' : 'More fields: PO number, ship to' }}
                    </button>
                    <div v-show="moreFields" id="guest-more-fields" class="mt-3 grid gap-3 sm:grid-cols-2">
                        <label class="min-w-0 text-sm"
                            >PO number <span class="text-xs text-muted-foreground">optional</span
                            ><input v-model="form.po_number" class="field mt-1" maxlength="60"
                        /></label>
                        <label class="min-w-0 text-sm"
                            >Ship to <span class="text-xs text-muted-foreground">optional</span
                            ><textarea
                                v-model="form.ship_to"
                                class="field mt-1"
                                rows="2"
                                maxlength="255"
                                autocomplete="section-client shipping street-address"
                            />
                        </label>
                    </div>
                </section>

                <section class="panel p-4 sm:p-6" aria-labelledby="guest-items">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <h2 id="guest-items" class="text-lg font-semibold">Line items</h2>
                        <label class="ml-auto flex items-center gap-2 text-sm text-muted-foreground"
                            >Charge by<select v-model="form.quantity_label" class="field w-28" data-test="quantity-label">
                                <option v-for="(label, value) in quantityLabels" :key="value" :value="value">{{ label }}</option>
                            </select></label
                        >
                        <button class="btn-secondary" type="button" :disabled="form.items.length >= 30" @click="addItem">
                            <Plus class="ic" aria-hidden="true" />Add line item
                        </button>
                    </div>
                    <div
                        v-for="(item, index) in form.items"
                        :key="item.key"
                        class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_44px] items-end gap-2 border-b border-border py-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_44px] xl:grid-cols-[minmax(0,2fr)_minmax(0,65px)_minmax(0,90px)_minmax(0,1fr)_44px]"
                    >
                        <label class="col-span-3 min-w-0 text-sm sm:col-span-4 xl:col-span-1">
                            Description *
                            <input
                                :id="`guest-item-${item.key}`"
                                v-model="item.description"
                                class="field mt-1"
                                placeholder="e.g. Design services"
                                required
                                maxlength="300"
                            />
                        </label>
                        <label class="min-w-0 text-sm">
                            {{ quantityLabels[form.quantity_label] ?? 'Qty' }} *
                            <input
                                v-model.number="item.quantity"
                                type="number"
                                min=".01"
                                max="100000"
                                step=".01"
                                class="field mt-1 text-right"
                                required
                            />
                        </label>
                        <label class="min-w-0 text-sm">
                            Rate *
                            <input
                                v-model.number="item.rate"
                                type="number"
                                min="0"
                                max="1000000"
                                step=".01"
                                class="field mt-1 text-right"
                                placeholder="0.00"
                                required
                            />
                        </label>
                        <div
                            class="col-span-2 row-start-3 flex min-w-0 items-baseline justify-between gap-2 text-sm font-medium break-all tabular-nums sm:col-span-1 sm:row-start-auto sm:block sm:pb-2 sm:text-right"
                        >
                            <span class="shrink-0 text-xs font-normal text-muted-foreground sm:block">Amount</span>
                            {{ formatMoney(taxes.lines[index], form.currency) }}
                        </div>
                        <button
                            v-if="form.items.length > 1"
                            class="btn-icon col-start-3 row-start-2 mb-1 sm:col-start-auto sm:row-start-auto"
                            type="button"
                            :aria-label="`Remove line item ${index + 1}`"
                            @click="form.items.splice(index, 1)"
                        >
                            <Trash2 class="ic" aria-hidden="true" />
                        </button>
                        <label v-if="showOverrides" class="col-span-full text-sm">
                            Tax for line {{ index + 1 }}
                            <select v-model="item.tax_code" class="field mt-1">
                                <option :value="null">Use invoice tax</option>
                                <option v-for="(tax, code) in availableTaxes" :key="code" :value="code">{{ tax.label }}</option>
                            </select>
                        </label>
                    </div>
                    <p v-if="form.items.length === 30" class="mt-3 text-xs text-muted-foreground">30 line items per invoice.</p>
                </section>

                <section class="panel space-y-4 p-4 sm:p-6" aria-labelledby="guest-totals">
                    <h2 id="guest-totals" class="text-lg font-semibold">Tax and adjustments</h2>
                    <div>
                        <label class="block text-sm">
                            Invoice tax
                            <select v-model="invoiceTax" class="field mt-1" data-test="invoice-tax">
                                <option v-for="(tax, code) in availableTaxes" :key="code" :value="code">{{ tax.label }}</option>
                            </select>
                        </label>
                        <p class="mt-1 text-xs text-muted-foreground">Applies to all line items unless you choose a different tax for a line.</p>
                        <button
                            type="button"
                            class="mt-2 text-sm font-medium text-primary hover:underline"
                            :aria-expanded="showOverrides"
                            @click="showOverrides = !showOverrides"
                        >
                            {{ showOverrides ? 'Hide line item tax options' : 'Set tax on individual lines' }}
                        </button>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <template v-if="customTax">
                            <label class="block text-sm"
                                >Custom tax name<input v-model="form.tax_name" class="field mt-1" maxlength="40" placeholder="Tax"
                            /></label>
                            <label class="block text-sm"
                                >Custom tax rate (%) *<input
                                    v-model.number="form.tax_percent"
                                    type="number"
                                    min=".001"
                                    max="100"
                                    step=".001"
                                    class="field mt-1"
                                    required
                            /></label>
                        </template>
                        <div class="text-sm">
                            <label for="guest-discount">Discount</label>
                            <div class="mt-1 flex gap-1">
                                <input
                                    id="guest-discount"
                                    v-model.number="form.discount"
                                    type="number"
                                    min="0"
                                    :max="form.discount_type === 'amount' ? 10000000 : 100"
                                    step=".01"
                                    class="field min-w-0 flex-1"
                                />
                                <select v-model="form.discount_type" class="field w-20" aria-label="Discount type">
                                    <option value="percent">%</option>
                                    <option value="amount">{{ currencySymbol(form.currency) }}</option>
                                </select>
                            </div>
                        </div>
                        <label class="block text-sm"
                            >Shipping<input v-model.number="form.shipping" type="number" min="0" max="10000000" step=".01" class="field mt-1"
                        /></label>
                        <label class="block text-sm"
                            >Amount paid <span class="text-xs text-muted-foreground">optional</span
                            ><input
                                v-model.number="form.amount_paid"
                                type="number"
                                min="0"
                                :max="taxes.total"
                                step=".01"
                                class="field mt-1"
                                :aria-invalid="overpaid"
                                aria-describedby="guest-paid-help"
                            /><span
                                id="guest-paid-help"
                                class="mt-1 block text-xs"
                                :class="overpaid ? 'text-destructive' : 'text-muted-foreground'"
                                >{{ overpaid ? 'More than the invoice total.' : 'Shows a balance due on the invoice.' }}</span
                            ></label
                        >
                        <label class="block text-sm">Notes<textarea v-model="form.notes" class="field mt-1" rows="2" maxlength="2000" /></label>
                        <label class="block text-sm"
                            >Payment instructions<textarea v-model="form.terms" class="field mt-1" rows="2" maxlength="2000" />
                        </label>
                    </div>
                </section>

                <p v-if="error" role="alert" class="panel p-3 text-sm text-destructive">{{ error }}</p>
                <div class="panel hidden items-center justify-between gap-3 p-4 lg:flex">
                    <div class="text-sm text-muted-foreground">
                        Total <strong class="ml-1 text-base text-foreground">{{ formatMoney(taxes.total, form.currency) }}</strong>
                    </div>
                    <button class="btn-primary" type="submit" :disabled="busy">
                        <Download class="ic" aria-hidden="true" />{{ busy ? 'Preparing PDF…' : 'Download PDF' }}
                    </button>
                </div>
            </form>

            <section id="guest-preview" tabindex="-1" class="min-w-0 scroll-mt-4 lg:sticky lg:top-6" aria-label="Invoice preview">
                <h2 class="mb-3 font-semibold">Live preview</h2>
                <InvoicePaper
                    :invoice="{ ...form, items, status: 'draft' }"
                    :business="business"
                    :currency="form.currency"
                    :totals="taxes"
                    :payments="payments"
                    :tax-codes="taxCodes"
                    hide-status
                />
            </section>
        </div>
        <div
            v-show="editorInView"
            class="fixed inset-x-0 bottom-0 z-20 border-t border-input bg-card px-4 pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] lg:hidden"
        >
            <div class="mx-auto grid max-w-md grid-cols-2 gap-x-3 gap-y-1">
                <p class="col-span-2 text-sm text-muted-foreground">
                    Total <strong class="ml-1 text-foreground">{{ formatMoney(taxes.total, form.currency) }}</strong>
                </p>
                <a href="#guest-preview" class="btn-secondary h-11">Preview</a>
                <button class="btn-primary h-11 px-2" type="submit" form="guest-invoice-form" :disabled="busy">
                    <Download class="ic" aria-hidden="true" />{{ busy ? 'Preparing…' : 'Download PDF' }}
                </button>
            </div>
        </div>
    </div>

    <ConfirmDialog
        :open="confirmDelete !== null"
        :title="`Delete ${confirmDelete?.form.invoice_number || 'this invoice'}?`"
        description="It will be removed from this browser. Download the PDF first if you need it."
        confirm-label="Delete invoice"
        @update:open="(open: boolean) => !open && (confirmDelete = null)"
        @confirm="confirmDelete && deleteInvoice(confirmDelete)"
    />

    <dialog
        ref="signupPrompt"
        aria-labelledby="guest-signup-heading"
        aria-describedby="guest-signup-description"
        class="panel fixed inset-0 m-auto w-[calc(100%-2rem)] max-w-md p-6 text-foreground backdrop:bg-slate-950/50 sm:p-8"
    >
        <CircleCheck class="mb-4 size-6 text-primary" aria-hidden="true" />
        <h2 id="guest-signup-heading" class="text-xl font-semibold">Your PDF is ready</h2>
        <p id="guest-signup-description" class="mt-2 text-sm text-muted-foreground">
            Save this invoice and find it later: create a free account, and the invoices in this browser come with you.
        </p>
        <div class="mt-6 grid gap-2 sm:flex sm:flex-wrap">
            <Link :href="register().url" class="btn-primary h-11 w-full sm:w-auto">Create a free account</Link>
            <Link :href="login().url" class="btn-secondary h-11 w-full sm:w-auto">Sign in</Link>
            <form method="dialog">
                <button type="submit" class="btn-secondary h-11 w-full sm:w-auto" autofocus>Continue without an account</button>
            </form>
        </div>
    </dialog>
</template>

<style scoped>
@media (max-width: 63.999rem) {
    .guest-editor :deep(.field) {
        min-height: 2.75rem;
        font-size: 1rem;
        scroll-margin-bottom: 7rem;
    }

    .guest-editor :deep(.btn-icon) {
        min-height: 2.75rem;
        min-width: 2.75rem;
    }
}
</style>
