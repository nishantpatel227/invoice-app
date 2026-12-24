<script setup lang="ts">
// The free invoice editor (no account needed): form, live preview and PDF download.
// Used on the home page.
import InvoicePaper from '@/Components/invoice/InvoicePaper.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import ThemeSwitch from '@/Components/ui/ThemeSwitch.vue';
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
import { type DemoText, useInvoiceDemo } from '@/lib/invoiceDemo';
import { currencyCode, currencyForLocale, currencySymbol, formatMoney, usesCanadianTax } from '@/lib/money';
import { quantityLabels } from '@/lib/status';
import { calculateTotals } from '@/lib/totals';
import { login, register } from '@/routes';
import { download } from '@/routes/guest-invoice';
import type { LineItem, TaxCodes } from '@/types';
import NumberFlow from '@number-flow/vue';
import { Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { ArrowRight, CircleCheck, Copy, Download, FilePlus, History, ImagePlus, Plus, Trash2, X } from 'lucide-vue-next';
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
/** Fields an invoice can do without. Each is a small "+" button until it's tapped or has a value. */
const optional = {
    from: { from_address: 'Address', tax_number: 'Tax no.' },
    to: { to_address: 'Address' },
    details: { due_date: 'Due date', po_number: 'PO number', ship_to: 'Ship to' },
    extras: { discount: 'Discount', shipping: 'Shipping', amount_paid: 'Already paid', notes: 'Notes', terms: 'Payment details' },
};
type OptionalField =
    'from_address' | 'tax_number' | 'to_address' | 'due_date' | 'po_number' | 'ship_to' | 'discount' | 'shipping' | 'amount_paid' | 'notes' | 'terms';
const optionalFields = Object.values(optional).flatMap((group) => Object.keys(group)) as OptionalField[];
const filledFields = () => optionalFields.filter((key) => Number(form.value[key]) !== 0);
const opened = ref(new Set<OptionalField>());
watch(form, () => filledFields().forEach((key) => opened.value.add(key)), { deep: true });
const closedIn = (group: keyof typeof optional) =>
    (Object.entries(optional[group]) as [OptionalField, string][])
        .filter(([key]) => !opened.value.has(key))
        .map(([key, label]) => ({ key, label: key === 'tax_number' && canadian.value ? 'GST/HST' : label }));
async function openField(key: OptionalField) {
    opened.value.add(key);
    await nextTick();
    document.querySelector<HTMLElement>(`[data-optional="${key}"]`)?.focus();
}
const customTerms = ref(false);

/** Phones show one step at a time; computers show all three. */
const steps = ['You and client', 'The work', 'Tax and extras'];
const step = ref(1);
/** Empty fields only turn red once the visitor has tried to move on, never on a step they just opened. */
const tried = ref(false);
async function goTo(next: number) {
    takeOver();
    step.value = next;
    tried.value = false;
    await nextTick();
    const sheet = document.getElementById('guest-invoice-form');
    if (sheet && sheet.getBoundingClientRect().top < 0) sheet.scrollIntoView({ block: 'start' });
    document.querySelector<HTMLElement>(`[data-step="${next}"] h3`)?.focus({ preventScroll: true });
}
/** The first field that still needs an answer, in one step or in the whole form. */
const missing = (within: string) => document.querySelector<HTMLInputElement>(`#guest-invoice-form ${within} :is(input, select, textarea):invalid`);
/** Next on a phone, Download on the last step and on computers. Enter in a field does the same. */
function submit() {
    takeOver();
    if (step.value === steps.length || !matchMedia('(max-width: 63.999rem)').matches) return downloadIfComplete();
    const field = missing(`[data-step="${step.value}"]`);
    tried.value = !!field;
    if (field) field.reportValidity();
    else goTo(step.value + 1);
}
async function downloadIfComplete() {
    takeOver();
    const field = missing('');
    tried.value = !!field;
    if (!field) return downloadPdf();
    previewSheet.value?.close();
    step.value = Number(field.closest<HTMLElement>('[data-step]')?.dataset.step ?? 1);
    await nextTick();
    field.reportValidity();
}

/** On phones the preview opens over the whole screen. */
const previewSheet = ref<HTMLDialogElement | null>(null);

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
    opened.value = new Set(filledFields());
    customTerms.value = Boolean(form.value.payment_terms) && !(form.value.payment_terms in paymentTerms);
    error.value = '';
    step.value = 1;
    tried.value = false;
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
const editorInView = ref(false);
/** Not while the example plays: the first screen stays clean until the visitor starts. */
const showDock = computed(() => editorInView.value && mode.value === 'yours');
let observer: IntersectionObserver | undefined;
onMounted(() => {
    if (!root.value || typeof IntersectionObserver === 'undefined') return;
    observer = new IntersectionObserver(([entry]) => (editorInView.value = entry.isIntersecting), { rootMargin: '0px 0px -80px 0px' });
    observer.observe(document.getElementById('guest-invoice-form')!);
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
// The preview, with stand-ins until the visitor types their own
const { mode, text: demo, start: startDemo, takeOver } = useInvoiceDemo(pointAt);
const cursor = ref({ x: 0, y: 0, shown: false });
/** On phones the cursor works on the small invoice, because the fields are further down. Spots are parts of its width and height. */
const peek = ref<HTMLElement | null>(null);
const peekSpots = { from_name: [0.22, 0.32], to_name: [0.2, 0.56], description: [0.72, 0.5], rate: [0.72, 0.5] };
function pointAt(field: keyof DemoText) {
    if (!root.value || !peek.value) return;
    const phone = peek.value.offsetParent !== null;
    const at = phone ? peek.value : document.querySelector<HTMLElement>(`[data-demo="${field}"]`);
    if (!at) return;
    const box = at.getBoundingClientRect();
    const from = root.value.getBoundingClientRect();
    const [x, y] = phone ? peekSpots[field] : [Math.min(150 / box.width, 0.55), 0.62];
    cursor.value = { x: box.left - from.left + box.width * x, y: box.top - from.top + box.height * y, shown: true };
}
/** Tapping the example starts the visitor's own invoice; after that it opens the preview. */
function tapPeek() {
    if (mode.value === 'yours') previewSheet.value?.showModal();
    else document.getElementById('guest-from-name')?.focus();
}
onMounted(() => {
    if (!history.value.invoices.length) startDemo();
});
const demoPaper = computed(() => {
    const items = [{ description: demo.value.description || '…', quantity: 1, rate: Number(demo.value.rate) || 0, tax_code: 'none' }];
    return {
        ...yourPaper.value,
        invoice: { ...yourPaper.value.invoice, to_name: demo.value.to_name || '…', items },
        business: { ...business.value, name: demo.value.from_name || '…' },
        totals: calculateTotals(items, {}, props.taxCodes),
        payments: [],
    };
});
const paper = computed(() => (mode.value === 'yours' ? yourPaper.value : demoPaper.value));
const paperLabel = computed(() => ({ typing: 'Example', invite: 'Your turn: start typing', yours: 'Live preview' })[mode.value]);
const yourPaper = computed(() => ({
    invoice: {
        ...form.value,
        to_name: form.value.to_name || 'Your client',
        items: items.value.map((item) => ({ ...item, description: item.description || 'Your work' })),
        status: 'draft',
    },
    business: business.value,
    currency: form.value.currency,
    totals: taxes.value,
    payments: payments.value,
    taxCodes: props.taxCodes,
    hideStatus: true,
}));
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
    <div ref="root" class="guest-editor relative grid gap-x-6 lg:grid-cols-2">
        <div class="min-w-0 lg:col-span-2">
            <slot />
            <h2 id="create-invoice" class="sr-only">Create your invoice</h2>
            <div v-if="history.invoices.length" class="mb-4 flex flex-wrap gap-2">
                <button class="on-blue" type="button" :aria-expanded="showHistory" aria-controls="guest-history" @click="showHistory = !showHistory">
                    <History class="ic" aria-hidden="true" />Your invoices ({{ history.invoices.length }})
                </button>
                <button class="on-blue" type="button" @click="newInvoice"><FilePlus class="ic" aria-hidden="true" />New invoice</button>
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
        </div>

        <div class="min-w-0">
            <!-- Phones: the top of the live invoice, tucked behind the form. Tap it for the full preview. -->
            <button
                ref="peek"
                type="button"
                class="peek rise"
                style="--i: 4"
                :aria-label="mode === 'yours' ? 'See the full invoice' : 'Start your invoice'"
                @click="tapPeek"
            >
                <span class="chip" :class="mode">{{ paperLabel }}</span>
                <span class="peek-paper" inert><InvoicePaper v-bind="paper" /></span>
            </button>

            <form
                id="guest-invoice-form"
                class="sheet stack scroll-mt-3 lg:h-full"
                :class="{ tried }"
                novalidate
                @submit.prevent="submit"
                @focusin="takeOver"
                @pointerdown="takeOver"
            >
                <ol class="steps" aria-label="Steps">
                    <li v-for="(label, i) in steps" :key="label">
                        <button
                            type="button"
                            :class="{ on: step === i + 1, done: step > i + 1 }"
                            :aria-current="step === i + 1 ? 'step' : undefined"
                            :data-test="`step-${i + 1}`"
                            @click="goTo(i + 1)"
                        >
                            {{ label }}
                        </button>
                    </li>
                </ol>
                <section data-step="1" :class="step !== 1 && 'max-lg:hidden'" aria-labelledby="guest-details">
                    <header>
                        <span class="step" aria-hidden="true">1</span>
                        <h3 id="guest-details" tabindex="-1">You and your client</h3>
                        <p class="ml-auto text-xs">* required</p>
                    </header>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <fieldset class="min-w-0">
                            <legend class="mb-1.5 text-sm font-semibold">From</legend>
                            <div class="cells">
                                <label class="cell" :class="mode === 'invite' && 'invite'"
                                    >Business name *<input
                                        id="guest-from-name"
                                        data-demo="from_name"
                                        :placeholder="demo.from_name"
                                        v-model="form.from_name"
                                        class="field"
                                        required
                                        maxlength="160"
                                        autocomplete="section-sender organization"
                                /></label>
                                <label v-if="opened.has('from_address')" class="cell"
                                    >Business address<textarea
                                        data-optional="from_address"
                                        v-model="form.from_address"
                                        class="field"
                                        rows="1"
                                        maxlength="500"
                                        autocomplete="section-sender street-address"
                                    />
                                </label>
                                <label v-if="opened.has('tax_number')" class="cell"
                                    >{{ taxNumberLabel }}<input data-optional="tax_number" v-model="form.tax_number" class="field" maxlength="60"
                                /></label>
                            </div>
                            <div class="pills">
                                <label class="pill cursor-pointer" title="PNG or JPEG, up to 500 KB">
                                    <img v-if="logoUrl" :src="logoUrl" alt="Your logo" class="h-6 w-6 rounded bg-white object-contain" /><ImagePlus
                                        v-else
                                        class="h-3.5 w-3.5"
                                        aria-hidden="true"
                                    /><span v-if="!logoUrl" class="sr-only">Add </span>{{ logoUrl ? 'Change logo' : 'Logo' }}
                                    <input ref="logoInput" type="file" accept="image/png,image/jpeg" class="sr-only" @change="selectLogo" />
                                </label>
                                <button v-if="logoUrl" class="pill" type="button" @click="removeLogo">Remove logo</button>
                                <button
                                    v-for="field in closedIn('from')"
                                    :key="field.key"
                                    type="button"
                                    class="pill"
                                    :data-test="`add-${field.key}`"
                                    @click="openField(field.key)"
                                >
                                    <Plus class="h-3.5 w-3.5" aria-hidden="true" /><span class="sr-only">Add </span>{{ field.label }}
                                </button>
                            </div>
                        </fieldset>
                        <fieldset class="min-w-0">
                            <legend class="mb-1.5 text-sm font-semibold">Bill to</legend>
                            <div class="cells">
                                <label class="cell"
                                    >Client name *<input
                                        id="guest-to-name"
                                        data-demo="to_name"
                                        :placeholder="demo.to_name"
                                        v-model="form.to_name"
                                        class="field"
                                        required
                                        maxlength="160"
                                        autocomplete="section-client organization"
                                /></label>
                                <label v-if="opened.has('to_address')" class="cell"
                                    >Billing address<textarea
                                        data-optional="to_address"
                                        v-model="form.to_address"
                                        class="field"
                                        rows="1"
                                        maxlength="500"
                                        autocomplete="section-client billing street-address"
                                    />
                                </label>
                            </div>
                            <div class="pills">
                                <button
                                    v-for="field in closedIn('to')"
                                    :key="field.key"
                                    type="button"
                                    class="pill"
                                    :data-test="`add-${field.key}`"
                                    @click="openField(field.key)"
                                >
                                    <Plus class="h-3.5 w-3.5" aria-hidden="true" /><span class="sr-only">Add </span>{{ field.label }}
                                </button>
                            </div>
                        </fieldset>
                    </div>

                    <div class="cells flow mt-3">
                        <label class="cell basis-2/5 lg:basis-24"
                            >Invoice number *<input id="guest-number" v-model="form.invoice_number" class="field" required maxlength="60"
                        /></label>
                        <label class="cell basis-2/5 lg:basis-16"
                            >Currency *<input
                                :value="form.currency"
                                class="field uppercase"
                                required
                                pattern="[A-Z]{3}"
                                maxlength="3"
                                @input="form.currency = ($event.target as HTMLInputElement).value.toUpperCase()"
                        /></label>
                        <label class="cell basis-2/5 lg:basis-36"
                            >Issue date *<input
                                id="guest-date"
                                v-model="form.date"
                                type="date"
                                class="field"
                                required
                                @change="form.date = ($event.target as HTMLInputElement).value"
                        /></label>
                        <label class="cell basis-2/5 lg:basis-24"
                            >Payment terms<select id="guest-terms" v-model="termsChoice" class="field">
                                <option value="">None</option>
                                <option v-for="label in Object.keys(paymentTerms)" :key="label" :value="label">{{ label }}</option>
                                <option value="custom">Custom…</option>
                            </select></label
                        >
                        <label v-if="opened.has('due_date')" class="cell basis-40"
                            >Due date<input
                                data-optional="due_date"
                                id="guest-due"
                                v-model="form.due_date"
                                type="date"
                                class="field"
                                :class="dueBeforeIssue && 'field-err'"
                                :min="form.date"
                                @change="dueChanged(($event.target as HTMLInputElement).value)"
                            />
                            <span v-if="dueBeforeIssue" class="err block" role="alert">Can't be before the issue date.</span></label
                        >
                        <label v-if="customTerms" class="cell basis-40"
                            >Custom terms<input v-model="form.payment_terms" class="field" maxlength="60" placeholder="e.g. 50% upfront"
                        /></label>

                        <label v-if="opened.has('po_number')" class="cell basis-40"
                            >PO number<input data-optional="po_number" v-model="form.po_number" class="field" maxlength="60"
                        /></label>
                        <label v-if="opened.has('ship_to')" class="cell basis-40"
                            >Ship to<textarea
                                data-optional="ship_to"
                                v-model="form.ship_to"
                                class="field"
                                rows="1"
                                maxlength="255"
                                autocomplete="section-client shipping street-address"
                            />
                        </label>
                    </div>
                    <div class="pills">
                        <button
                            v-for="field in closedIn('details')"
                            :key="field.key"
                            type="button"
                            class="pill"
                            :data-test="`add-${field.key}`"
                            @click="openField(field.key)"
                        >
                            <Plus class="h-3.5 w-3.5" aria-hidden="true" /><span class="sr-only">Add </span>{{ field.label }}
                        </button>
                    </div>
                </section>

                <section data-step="2" :class="step !== 2 && 'max-lg:hidden'" aria-labelledby="guest-items">
                    <header>
                        <span class="step" aria-hidden="true">2</span>
                        <h3 id="guest-items" tabindex="-1">The work</h3>
                        <label class="charge"
                            >Charge by<select v-model="form.quantity_label" class="field" data-test="quantity-label">
                                <option v-for="(label, value) in quantityLabels" :key="value" :value="value">{{ label }}</option>
                            </select></label
                        >
                    </header>
                    <div v-for="(item, index) in form.items" :key="item.key" class="mb-3 flex items-start gap-1">
                        <div class="cells min-w-0 flex-1 grid-cols-[3fr_4fr_5fr] xl:grid-cols-[minmax(0,1fr)_84px_116px_124px]">
                            <label class="cell col-span-3 xl:col-span-1"
                                >Description *<input
                                    :id="`guest-item-${item.key}`"
                                    v-model="item.description"
                                    class="field"
                                    :data-demo="index ? undefined : 'description'"
                                    :placeholder="(!index && demo.description) || 'e.g. Design services'"
                                    required
                                    maxlength="300"
                                />
                            </label>
                            <label class="cell"
                                >{{ quantityLabels[form.quantity_label] ?? 'Qty' }} *<input
                                    v-model.number="item.quantity"
                                    type="number"
                                    inputmode="decimal"
                                    min=".01"
                                    max="100000"
                                    step=".01"
                                    class="field"
                                    required
                                />
                            </label>
                            <label class="cell"
                                >Rate *<input
                                    v-model.number="item.rate"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    max="1000000"
                                    step=".01"
                                    class="field"
                                    :data-demo="index ? undefined : 'rate'"
                                    :placeholder="(!index && demo.rate) || '0.00'"
                                    required
                                />
                            </label>
                            <div class="cell">
                                Amount
                                <div class="num mt-1 text-[15px] font-semibold break-all text-foreground">
                                    {{ formatMoney(taxes.lines[index], form.currency) }}
                                </div>
                            </div>
                            <label v-if="showOverrides" class="cell col-span-full"
                                >Tax for line {{ index + 1
                                }}<select v-model="item.tax_code" class="field">
                                    <option :value="null">Use invoice tax</option>
                                    <option v-for="(tax, code) in availableTaxes" :key="code" :value="code">{{ tax.label }}</option>
                                </select>
                            </label>
                        </div>
                        <button
                            v-if="form.items.length > 1"
                            class="btn-icon mt-3"
                            type="button"
                            :aria-label="`Remove line item ${index + 1}`"
                            @click="form.items.splice(index, 1)"
                        >
                            <Trash2 class="ic" aria-hidden="true" />
                        </button>
                    </div>
                    <div class="pills">
                        <button class="pill" type="button" :disabled="form.items.length >= 30" @click="addItem">
                            <Plus class="h-3.5 w-3.5" aria-hidden="true" />Add line item
                        </button>
                        <button type="button" class="pill" :aria-expanded="showOverrides" @click="showOverrides = !showOverrides">
                            {{ showOverrides ? 'Hide tax per line' : 'Tax per line' }}
                        </button>
                    </div>
                    <p v-if="form.items.length === 30" class="mt-3 text-xs text-muted-foreground">30 line items per invoice.</p>
                </section>

                <section data-step="3" :class="step !== 3 && 'max-lg:hidden'" aria-labelledby="guest-totals">
                    <header>
                        <span class="step" aria-hidden="true">3</span>
                        <h3 id="guest-totals" tabindex="-1">Tax and extras</h3>
                    </header>
                    <div class="cells flow">
                        <label class="cell basis-full"
                            >Invoice tax<select v-model="invoiceTax" class="field" data-test="invoice-tax">
                                <option v-for="(tax, code) in availableTaxes" :key="code" :value="code">{{ tax.label }}</option>
                            </select>
                        </label>
                        <template v-if="customTax">
                            <label class="cell basis-2/5"
                                >Custom tax name<input v-model="form.tax_name" class="field" maxlength="40" placeholder="Tax"
                            /></label>
                            <label class="cell basis-2/5"
                                >Custom tax rate (%) *<input
                                    v-model.number="form.tax_percent"
                                    type="number"
                                    inputmode="decimal"
                                    min=".001"
                                    max="100"
                                    step=".001"
                                    class="field"
                                    required
                            /></label>
                        </template>
                        <div v-if="opened.has('discount')" class="cell basis-36">
                            <label for="guest-discount">Discount</label>
                            <div class="flex gap-2">
                                <input
                                    id="guest-discount"
                                    data-optional="discount"
                                    v-model.number="form.discount"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    :max="form.discount_type === 'amount' ? 10000000 : 100"
                                    step=".01"
                                    class="field min-w-0 flex-1"
                                />
                                <select v-model="form.discount_type" class="field w-14 shrink-0" aria-label="Discount type">
                                    <option value="percent">%</option>
                                    <option value="amount">{{ currencySymbol(form.currency) }}</option>
                                </select>
                            </div>
                        </div>
                        <label v-if="opened.has('shipping')" class="cell basis-32"
                            >Shipping<input
                                data-optional="shipping"
                                v-model.number="form.shipping"
                                type="number"
                                inputmode="decimal"
                                min="0"
                                max="10000000"
                                step=".01"
                                class="field"
                        /></label>
                        <label v-if="opened.has('amount_paid')" class="cell basis-32"
                            >Already paid<input
                                data-optional="amount_paid"
                                v-model.number="form.amount_paid"
                                type="number"
                                inputmode="decimal"
                                min="0"
                                :max="taxes.total"
                                step=".01"
                                class="field"
                                :class="overpaid && 'field-err'"
                                :aria-invalid="overpaid"
                                aria-describedby="guest-paid-help"
                            /><span id="guest-paid-help" :class="overpaid ? 'err block' : 'sr-only'">{{
                                overpaid ? 'More than the invoice total.' : 'Shows a balance due on the invoice.'
                            }}</span></label
                        >
                        <label v-if="opened.has('notes')" class="cell basis-56"
                            >Notes<textarea
                                data-optional="notes"
                                v-model="form.notes"
                                class="field"
                                rows="1"
                                maxlength="2000"
                                placeholder="Thank you for your business"
                            />
                        </label>
                        <label v-if="opened.has('terms')" class="cell basis-56"
                            >Payment details<textarea
                                data-optional="terms"
                                v-model="form.terms"
                                class="field"
                                rows="1"
                                maxlength="2000"
                                placeholder="How your client should pay you"
                            />
                        </label>
                    </div>
                    <div class="pills">
                        <button
                            v-for="field in closedIn('extras')"
                            :key="field.key"
                            type="button"
                            class="pill"
                            :data-test="`add-${field.key}`"
                            @click="openField(field.key)"
                        >
                            <Plus class="h-3.5 w-3.5" aria-hidden="true" /><span class="sr-only">Add </span>{{ field.label }}
                        </button>
                    </div>
                </section>
            </form>
        </div>

        <!-- Computers: the invoice itself is the right-hand card. It stays in view as the form scrolls. -->
        <section id="guest-preview" class="desk hidden min-w-0 lg:block" aria-label="Invoice preview">
            <div class="sticky top-0 flex max-h-dvh flex-col">
                <div class="desk-bar">
                    <div class="min-w-0">
                        <span class="block text-[13px] text-muted-foreground">{{ paperLabel }}</span>
                        <NumberFlow
                            class="num text-[28px] leading-none font-semibold tracking-tight"
                            :value="paper.totals.total"
                            locales="en-CA"
                            :format="{ style: 'currency', currency: currencyCode(form.currency) }"
                        />
                    </div>
                    <button class="btn-primary btn-lg cta" type="submit" form="guest-invoice-form" :disabled="busy" :aria-busy="busy">
                        <Download class="ic" aria-hidden="true" />{{ busy ? 'Preparing PDF…' : 'Download PDF' }}
                    </button>
                </div>
                <p v-if="error" role="alert" class="bg-card px-6 pb-4 text-sm font-medium text-destructive">{{ error }}</p>
                <div class="min-h-0 overflow-y-auto">
                    <InvoicePaper v-bind="paper" class="rounded-none! border-0! shadow-none!" />
                </div>
            </div>
        </section>

        <!-- The pretend cursor that fills in the example, then hands over -->
        <div
            v-if="mode !== 'yours' && cursor.shown"
            class="cursor"
            :class="mode"
            :style="{ transform: `translate(${cursor.x}px, ${cursor.y}px)` }"
            aria-hidden="true"
        >
            <svg viewBox="0 0 24 24" width="26" height="26">
                <path d="M4 2.5 20 11l-7 2.2L9.6 20z" fill="#16286a" stroke="#ffffff" stroke-width="1.8" stroke-linejoin="round" />
            </svg>
            <span>{{ mode === 'invite' ? 'Your turn' : 'Example' }}</span>
        </div>

        <!-- Phones: the total opens the preview, and one big button moves you on -->
        <div v-show="showDock" class="dock lg:hidden" :class="{ shown: showDock }">
            <p v-if="error" role="alert" class="pb-2 text-sm font-medium text-destructive">{{ error }}</p>
            <div class="flex items-center gap-3">
                <button type="button" class="total" data-test="open-preview" @click="previewSheet?.showModal()">
                    <span class="min-w-0"
                        ><strong class="num block truncate text-[17px] leading-tight font-semibold">{{
                            formatMoney(paper.totals.total, form.currency)
                        }}</strong
                        ><span class="text-xs text-muted-foreground">See preview</span></span
                    >
                </button>
                <ThemeSwitch />
                <button class="btn-primary cta next" type="submit" form="guest-invoice-form" :disabled="busy" :aria-busy="busy" data-test="next">
                    <template v-if="step < steps.length">Next<ArrowRight class="ic" aria-hidden="true" /></template>
                    <template v-else><Download class="ic" aria-hidden="true" />{{ busy ? 'Preparing…' : 'Download' }}</template>
                </button>
            </div>
        </div>

        <dialog id="guest-preview-sheet" ref="previewSheet" class="preview-sheet" aria-label="Invoice preview">
            <div class="flex h-full flex-col">
                <div class="flex items-center justify-between px-4 pt-[max(12px,env(safe-area-inset-top))] pb-3">
                    <h3 class="text-lg font-semibold">Your invoice</h3>
                    <button
                        type="button"
                        class="grid h-11 w-11 place-items-center rounded-full bg-white/15"
                        aria-label="Close preview"
                        @click="previewSheet?.close()"
                    >
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto px-3 pb-4"><InvoicePaper v-bind="paper" /></div>
                <div class="px-4 pt-3 pb-[max(16px,env(safe-area-inset-bottom))]">
                    <p v-if="error" role="alert" class="mb-3 rounded-xl bg-white p-3 text-sm font-medium text-red-700">{{ error }}</p>
                    <button type="button" class="btn-white w-full" :disabled="busy" :aria-busy="busy" @click="downloadIfComplete">
                        <Download class="ic" aria-hidden="true" />{{ busy ? 'Preparing…' : 'Download PDF' }}
                    </button>
                </div>
            </div>
        </dialog>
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
/* One sheet with three steps */
.sheet {
    position: relative;
    overflow: clip;
    border-radius: 24px;
    background: var(--card);
    box-shadow: var(--shadow-lg);
}
/* One calm sheet; a hairline and a number separate the steps */
.sheet > section {
    padding: 18px 20px 22px;
}
.sheet > section + section {
    border-top: 1px solid var(--border);
}
/* The invoice is the card: white paper day and night */
.desk {
    overflow: clip;
    border-radius: 24px;
    background: linear-gradient(var(--card) 48px, #ffffff 48px);
    box-shadow: var(--shadow-lg);
}
.desk-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 18px 24px;
    background: var(--card);
    color: var(--foreground);
}
.sheet header {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 36px;
    margin-bottom: 12px;
}
.sheet h3:focus {
    outline: none;
}
.sheet h3 {
    font-size: 20px;
    font-weight: 600;
    letter-spacing: -0.01em;
}
.step {
    display: grid;
    place-items: center;
    width: 28px;
    height: 28px;
    border-radius: 99px;
    background: var(--cta);
    color: var(--cta-foreground);
    font-size: 14px;
    font-weight: 700;
}

/* The example's cursor, the invitation, and the label on the invoice */
.cursor {
    position: absolute;
    top: 0;
    left: 0;
    z-index: 15;
    pointer-events: none;
    transition: transform 0.5s var(--ease-out);
}
.cursor span {
    display: block;
    margin: -4px 0 0 18px;
    padding: 5px 12px;
    border-radius: 4px 14px 14px;
    background: #0f1f56;
    box-shadow: var(--shadow-md);
    color: #ffffff;
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
}
.cursor.invite {
    animation: nudge 1.6s ease-in-out 6;
}
@keyframes nudge {
    50% {
        translate: 0 7px;
    }
}
.cell.invite::after {
    box-shadow:
        inset 0 0 0 2px #4fb6ee,
        inset 0 0 22px rgb(79 182 238 / 0.35);
}
.chip {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 5px 12px;
    border-radius: 999px;
    background: #0f1f56;
    color: #ffffff;
    font-size: 12px;
    font-weight: 600;
}
.chip::before {
    content: '';
    width: 7px;
    height: 7px;
    border-radius: 9px;
    background: #7fdcff;
}
.chip.typing::before {
    animation: blink 1s steps(2) infinite;
}
@keyframes blink {
    50% {
        opacity: 0.2;
    }
}
.peek {
    position: relative;
    display: block;
    width: calc(100% - 24px);
    height: 210px;
    margin: 0 12px -20px;
    overflow: hidden;
    border-radius: 14px 14px 0 0;
    container-type: inline-size;
    text-align: left;
}
/* Drawn at desktop width and shrunk, so the whole top of the invoice shows */
.peek-paper {
    display: block;
    width: 540px;
    transform: scale(calc(100cqw / 540px));
    transform-origin: 0 0;
}
.peek .chip {
    position: absolute;
    top: 14px;
    left: 50%;
    z-index: 1;
    transform: translateX(-50%);
}

@media (min-width: 64rem) {
    .peek,
    .sheet .steps {
        display: none;
    }
}

/* Phone steps: a bar that fills as you go */
.steps {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 6px;
    padding: 8px 20px 4px;
}
.steps button {
    width: 100%;
    min-height: 44px;
    padding-top: 10px;
    color: var(--muted-foreground);
    font-size: 13px;
    font-weight: 500;
    text-align: left;
    white-space: nowrap;
}
.steps button::before {
    content: '';
    display: block;
    height: 4px;
    margin-bottom: 7px;
    border-radius: 4px;
    background: linear-gradient(var(--cta), var(--cta)) 0 0 / 0 100% no-repeat var(--border);
    transition: background-size 0.45s var(--ease-out);
}
.steps button.on::before,
.steps button.done::before {
    background-size: 100% 100%;
}
.steps button.on {
    color: var(--foreground);
    font-weight: 600;
}
.dock {
    position: fixed;
    inset: auto 0 0;
    z-index: 20;
    padding: 10px 16px max(10px, env(safe-area-inset-bottom));
    border-top: 1px solid var(--border);
    background: color-mix(in srgb, var(--card) 94%, transparent);
    backdrop-filter: blur(12px);
    box-shadow: 0 -10px 30px -14px rgb(15 23 42 / 0.25);
}
.total {
    display: flex;
    flex: 1;
    align-items: center;
    gap: 10px;
    min-width: 0;
    min-height: 52px;
    text-align: left;
}
.next {
    min-width: 124px;
    height: 52px;
    border-radius: 14px;
    font-size: 16px;
    font-weight: 600;
}
.on-blue {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    min-height: 44px;
    padding: 0 16px;
    border-radius: 12px;
    background: color-mix(in srgb, var(--ink-blue) 12%, transparent);
    color: var(--ink-blue);
    font-size: 14px;
    font-weight: 500;
}
.on-blue:hover {
    background: color-mix(in srgb, var(--ink-blue) 20%, transparent);
}
.preview-sheet {
    width: 100%;
    max-width: none;
    height: 100dvh;
    max-height: none;
    margin: 0;
    border: 0;
    background: #0f1f56;
    color: #ffffff;
}
.preview-sheet[open] {
    animation: slide-up 0.4s var(--ease-out);
}

/* Fields share one outline, split by hairlines, with the label inside each cell */
.cells {
    display: grid;
    gap: 1px;
    overflow: hidden;
    border: 1px solid var(--input);
    border-radius: 14px;
    background: var(--line);
}
/* Cells share each row and stretch to fill it */
.flow {
    display: flex;
    flex-wrap: wrap;
}
.flow > .cell {
    flex-grow: 1;
}
.cell {
    position: relative;
    display: block;
    min-width: 0;
    padding: 8px 14px 6px;
    background: var(--field);
    color: var(--muted-foreground);
    font-size: 12px;
    transition: background-color var(--dur-fast);
}
label.cell {
    cursor: text;
}
label.cell:hover {
    background: color-mix(in srgb, var(--muted) 55%, var(--field));
}
.cell::after {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: 13px;
    pointer-events: none;
}
.cell:focus-within::after {
    box-shadow: inset 0 0 0 2px var(--ring);
}
.cell .field,
.charge .field {
    min-height: 28px;
    padding: 0;
    border: 0;
    border-radius: 0;
    background-color: transparent;
    box-shadow: none;
    font-size: 15px;
    color: var(--foreground);
}
.cell .field:focus-visible,
.charge .field:focus-visible {
    outline: none;
}
.cell textarea.field {
    display: block;
    padding-top: 3px;
    resize: none;
    field-sizing: content;
}
@supports not (field-sizing: content) {
    .cell textarea.field {
        min-height: 50px;
    }
}
.cell select.field,
.charge select.field {
    padding-right: 20px;
    cursor: pointer;
    background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%237f889c' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E")
        right center / 16px no-repeat;
}
.tried .cell:has(.field:user-invalid),
.cell:has(.field-err) {
    --ring: var(--destructive);
}
.tried .cell:has(.field:user-invalid)::after,
.cell:has(.field-err)::after {
    box-shadow: inset 0 0 0 2px var(--destructive);
}
.charge {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-left: auto;
    padding: 2px 12px;
    border: 1px solid var(--input);
    border-radius: 999px;
    background: var(--field);
    color: var(--muted-foreground);
    font-size: 13px;
    white-space: nowrap;
}
.charge .field {
    width: auto;
}
.charge:focus-within {
    box-shadow: 0 0 0 2px var(--ring);
}

.pills {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 10px;
}
.pills:empty {
    display: none;
}
.pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    min-height: 34px;
    padding: 0 11px;
    border-radius: 999px;
    background: var(--pill);
    color: var(--pill-foreground);
    font-size: 13px;
    font-weight: 600;
    transition:
        background-color var(--dur-fast),
        transform var(--dur-fast);
}
.pill:hover {
    background: var(--pill-hover);
}
.pill:active {
    transform: scale(0.96);
}
.pill:focus-within {
    outline: 2px solid var(--ring);
    outline-offset: 2px;
}
.pill:disabled {
    opacity: 0.5;
}

@media (min-width: 40rem) {
    .sheet > section {
        padding: 20px 24px 22px;
    }
}
@media (min-width: 64rem) {
    .pills {
        gap: 5px;
    }
    .pill {
        padding: 0 9px;
        font-size: 12.5px;
    }
}
@media (max-width: 63.999rem) {
    /* 16px stops iPhones zooming in on a tapped field */
    .guest-editor :deep(.field) {
        font-size: 1rem;
        scroll-margin-bottom: 7rem;
    }
    /* The step bar already shows the number */
    .step {
        display: none;
    }
    .sheet > section {
        animation: rise 0.35s var(--ease-out);
    }
    .guest-editor :deep(.btn-icon),
    .pill {
        min-height: 2.75rem;
        min-width: 2.75rem;
    }
}
</style>
