<script setup lang="ts">
// The free invoice editor (no account needed): the visitor types straight onto the invoice and downloads the PDF.
// Laid out like InvoicePaper.vue and the PDF, so keep the three in step.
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
import { type DemoText, useInvoiceDemo } from '@/lib/invoiceDemo';
import { currencies, currencyCode, currencySymbol, formatMoney, usesCanadianTax } from '@/lib/money';
import { quantityLabels } from '@/lib/status';
import { calculateTotals } from '@/lib/totals';
import { dashboard, login, register } from '@/routes';
import { download } from '@/routes/guest-invoice';
import type { LineItem, TaxCodes } from '@/types';
import NumberFlow from '@number-flow/vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { Bookmark, CircleCheck, Copy, Download, Eye, FilePlus, History, ImagePlus, Trash2, X } from 'lucide-vue-next';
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
    currency: 'CAD',
    discount: '' as number | string,
    discount_type: 'percent' as 'percent' | 'amount',
    amount_paid: '' as number | string,
    shipping: '' as number | string,
    tax_percent: '' as number | string,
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
/** Why the account prompt is open: the PDF was downloaded, or Save for later was pressed. */
const promptFor = ref<'download' | 'save'>('download');
const page = usePage();
const error = ref('');
const invoiceTax = ref('none');
const showOverrides = ref(false);
/** Fields an invoice can do without. Each is a small "+" button until it's tapped or has a value. */
const optional = {
    from: { from_address: 'Address', tax_number: 'Tax no.' },
    to: { to_address: 'Address', ship_to: 'Ship to' },
    totals: { discount: 'Discount', shipping: 'Shipping', amount_paid: 'Amount paid' },
    footer: { notes: 'Notes', terms: 'Payment details' },
};
type OptionalField = 'from_address' | 'tax_number' | 'to_address' | 'ship_to' | 'discount' | 'shipping' | 'amount_paid' | 'notes' | 'terms';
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

/** Empty fields only turn red once the visitor has tried to download. */
const tried = ref(false);
async function downloadIfComplete() {
    takeOver();
    const field = document.querySelector<HTMLInputElement>('#guest-invoice-form :is(input, select, textarea):invalid');
    tried.value = !!field;
    previewSheet.value?.close(); // so an error or a missing field is never behind it
    if (!field) return downloadPdf();
    await nextTick();
    field.reportValidity();
}
/** Enter moves to the next field; only the button downloads. */
function nextField(event: KeyboardEvent) {
    if (!(event.target instanceof HTMLInputElement)) return;
    event.preventDefault();
    const fields = [...document.querySelectorAll<HTMLElement>('#guest-invoice-form :is(input:not([type=file]), select, textarea)')];
    fields[fields.indexOf(event.target) + 1]?.focus();
}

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
            amount_paid: '',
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

// The Download bar is pinned to the bottom of the screen, but only while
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
/** An older invoice may use a currency that isn't in the list. */
const currencyChoices = computed(() => [...new Set([...currencies, form.value.currency])].filter(Boolean));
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
const businessName = computed(() => form.value.from_name || demo.value.from_name);
const initials = computed(() =>
    businessName.value
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => [...word][0]?.toUpperCase())
        .join(''),
);
// Until the visitor starts, an example types itself into the placeholders
// (cleared on focus or click, not pointerdown: iPhone Safari drops a tap when the page changes under the finger)
const { mode, text: demo, start: startDemo, takeOver } = useInvoiceDemo(pointAt);
const cursor = ref({ x: 0, y: 0, shown: false });
function pointAt(field: keyof DemoText) {
    const at = document.querySelector<HTMLElement>(`[data-demo="${field}"]`);
    if (!root.value || !at) return;
    const box = at.getBoundingClientRect();
    const from = root.value.getBoundingClientRect();
    cursor.value = { x: box.left - from.left + box.width * Math.min(150 / box.width, 0.55), y: box.top - from.top + box.height * 0.7, shown: true };
}
onMounted(() => {
    if (!history.value.invoices.length) startDemo();
});
/** What the invoice adds up to: the example's amounts while it plays, then the visitor's own. */
const totals = computed(() =>
    mode.value === 'yours'
        ? taxes.value
        : calculateTotals([{ quantity: 1, rate: Number(demo.value.rate) || 0, tax_code: 'none' }], {}, props.taxCodes),
);
const paid = computed(() => Number(form.value.amount_paid) || 0);
const balance = computed(() => Math.max(0, Math.round((totals.value.total - paid.value) * 100) / 100));
const money = (amount: number | string) => formatMoney(amount, form.value.currency);
const hint = (field: keyof DemoText, yours: string) => (mode.value === 'yours' ? yours : demo.value[field] || ' ');
/** One tax for the whole invoice sits beside its picker; two-part taxes and taxes per line are listed below it. */
const singleTax = computed(() => totals.value.taxes.length < 2 && !showOverrides.value);
const hasTax = computed(() => mode.value === 'yours' && items.value.some((item) => item.tax_code !== 'none'));
/** A Tax column: to read once something is taxed, to choose from while tax per line is open. */
const taxColumn = computed(() => showOverrides.value || hasTax.value);
const taxName = (code: string) => (code === 'none' ? '—' : props.taxCodes[code]?.label.split(' (')[0]);

/** The finished page as the PDF lays it out, shrunk to fit the screen. */
const previewSheet = ref<HTMLDialogElement | null>(null);
const previewZoom = ref(1);
const fitPreview = () => (previewZoom.value = Math.min(1.25, (document.documentElement.clientWidth - 24) / 640));
function openPreview() {
    fitPreview();
    previewSheet.value?.showModal();
}
onMounted(() => window.addEventListener('resize', fitPreview));
onUnmounted(() => window.removeEventListener('resize', fitPreview));
const preview = computed(() => ({
    invoice: { ...form.value, items: items.value, status: 'draft' },
    business: {
        name: form.value.from_name,
        address: form.value.from_address.split(/\r?\n/).filter(Boolean),
        tax_number: form.value.tax_number,
        tax_label: canadian.value ? 'GST/HST' : 'Tax no.',
        logo_url: logoUrl.value,
    },
    currency: form.value.currency,
    totals: taxes.value,
    payments: paid.value > 0 ? [{ amount: paid.value, paid_at: null }] : [],
    taxCodes: props.taxCodes,
    hideStatus: true,
}));
const overpaid = computed(() => paid.value > taxes.value.total);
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

function askToSignUp(reason: 'download' | 'save') {
    promptFor.value = reason;
    signupPrompt.value?.showModal();
}
/** An account picks up the invoices in this browser, so make sure this one is among them. */
function saveForLater() {
    saveCurrent();
    if (page.props.auth.user) router.visit(dashboard().url);
    else askToSignUp('save');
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

        if (!page.props.auth.user) askToSignUp('download');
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
    <div ref="root" class="guest-editor relative">
        <div class="min-w-0">
            <slot />
            <h2 id="create-invoice" class="sr-only">Create your invoice</h2>
            <div v-if="history.invoices.length" class="mx-auto mb-4 flex max-w-[1000px] flex-wrap gap-2">
                <button
                    class="btn-duo quiet h-11! text-[15px]!"
                    type="button"
                    :aria-expanded="showHistory"
                    aria-controls="guest-history"
                    @click="showHistory = !showHistory"
                >
                    <History class="ic" aria-hidden="true" />Your invoices ({{ history.invoices.length }})
                </button>
                <button class="btn-duo quiet h-11! text-[15px]!" type="button" @click="newInvoice">
                    <FilePlus class="ic" aria-hidden="true" />New invoice
                </button>
            </div>
            <p v-if="historyNotice || logoNotice" role="status" class="panel mx-auto mb-5 max-w-[1000px] p-3 text-sm text-muted-foreground">
                {{ historyNotice || logoNotice }}
            </p>

            <section
                v-if="showHistory && history.invoices.length"
                id="guest-history"
                class="panel mx-auto mb-6 max-w-[1000px] p-4 sm:p-6"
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

        <form
            id="guest-invoice-form"
            class="paper rise"
            style="--i: 4"
            :class="{ tried, example: mode !== 'yours' }"
            novalidate
            @submit.prevent="downloadIfComplete"
            @keydown.enter="nextField"
            @focusin="takeOver"
            @click="takeOver"
        >
            <div class="grid12 top">
                <div class="brand flex min-w-0 flex-wrap items-center gap-x-4">
                    <label class="logo" :class="{ empty: !logoUrl && !initials }" title="PNG or JPEG, up to 500 KB">
                        <img v-if="logoUrl" :src="logoUrl" alt="Your logo" class="max-h-14 max-w-40 object-contain" />
                        <template v-else-if="initials">{{ initials }}</template>
                        <ImagePlus v-else class="h-5 w-5" aria-hidden="true" />
                        <span class="sr-only">{{ logoUrl ? 'Change logo' : 'Add logo' }}</span>
                        <input ref="logoInput" type="file" accept="image/png,image/jpeg" class="sr-only" @change="selectLogo" />
                    </label>
                    <button v-if="logoUrl" class="add plain" type="button" @click="removeLogo">Remove logo</button>
                    <button v-else class="add" type="button" aria-hidden="true" tabindex="-1" @click="logoInput?.click()">Logo</button>
                </div>
                <div class="title side" aria-hidden="true">Invoice</div>
                <div class="side">
                    <label for="guest-number" class="tag">Invoice number</label>
                    <input id="guest-number" v-model="form.invoice_number" class="field text-right" required maxlength="60" />
                </div>
                <div class="party from">
                    <label for="guest-from-name" class="tag">From</label>
                    <input
                        id="guest-from-name"
                        v-model="form.from_name"
                        class="field"
                        :class="mode === 'invite' && 'invite'"
                        data-demo="from_name"
                        :placeholder="hint('from_name', 'Your business name')"
                        required
                        maxlength="160"
                        autocomplete="section-sender organization"
                    />
                    <textarea
                        v-if="opened.has('from_address')"
                        v-model="form.from_address"
                        data-optional="from_address"
                        class="field"
                        rows="2"
                        maxlength="500"
                        placeholder="Your address"
                        aria-label="Business address"
                        autocomplete="section-sender street-address"
                    />
                    <input
                        v-if="opened.has('tax_number')"
                        v-model="form.tax_number"
                        data-optional="tax_number"
                        class="field"
                        maxlength="60"
                        :placeholder="taxNumberLabel"
                        :aria-label="taxNumberLabel"
                    />
                    <div class="adds">
                        <button
                            v-for="field in closedIn('from')"
                            :key="field.key"
                            type="button"
                            class="add"
                            :aria-label="`Add ${field.label.replace('Add ', '')}`"
                            :data-test="`add-${field.key}`"
                            @click="openField(field.key)"
                        >
                            {{ field.label }}
                        </button>
                    </div>
                </div>
            </div>

            <div class="facts grid12">
                <div class="party">
                    <label for="guest-to-name" class="tag">Bill to</label>
                    <input
                        id="guest-to-name"
                        v-model="form.to_name"
                        class="field"
                        data-demo="to_name"
                        :placeholder="hint('to_name', 'Client name')"
                        required
                        maxlength="160"
                        autocomplete="section-client organization"
                    />
                    <textarea
                        v-if="opened.has('to_address')"
                        v-model="form.to_address"
                        data-optional="to_address"
                        class="field"
                        rows="2"
                        maxlength="500"
                        placeholder="Client address"
                        aria-label="Billing address"
                        autocomplete="section-client billing street-address"
                    />
                    <template v-if="opened.has('ship_to')">
                        <label for="guest-ship" class="tag">Ship to</label>
                        <textarea
                            id="guest-ship"
                            v-model="form.ship_to"
                            data-optional="ship_to"
                            class="field"
                            rows="1"
                            maxlength="255"
                            placeholder="Delivery address"
                            autocomplete="section-client shipping street-address"
                        />
                    </template>
                    <div class="adds">
                        <button
                            v-for="field in closedIn('to')"
                            :key="field.key"
                            type="button"
                            class="add"
                            :aria-label="`Add ${field.label.replace('Add ', '')}`"
                            :data-test="`add-${field.key}`"
                            @click="openField(field.key)"
                        >
                            {{ field.label }}
                        </button>
                    </div>
                </div>
                <div class="fact">
                    <label for="guest-date" class="tag">Issued</label>
                    <input
                        id="guest-date"
                        v-model="form.date"
                        type="date"
                        class="field"
                        required
                        @change="form.date = ($event.target as HTMLInputElement).value"
                    />
                </div>
                <div class="fact">
                    <label for="guest-terms" class="tag">Terms</label>
                    <select id="guest-terms" v-model="termsChoice" class="field">
                        <option value="">None</option>
                        <option v-for="label in Object.keys(paymentTerms)" :key="label" :value="label">{{ label }}</option>
                        <option value="custom">Custom…</option>
                    </select>
                    <input
                        v-if="customTerms"
                        v-model="form.payment_terms"
                        class="field"
                        maxlength="60"
                        placeholder="e.g. 50% upfront"
                        aria-label="Custom terms"
                    />
                </div>
                <div class="fact">
                    <label for="guest-due" class="tag">Due</label>
                    <input
                        id="guest-due"
                        v-model="form.due_date"
                        type="date"
                        class="field"
                        :class="{ 'field-err': dueBeforeIssue, blank: !form.due_date }"
                        :min="form.date"
                        @change="dueChanged(($event.target as HTMLInputElement).value)"
                    />
                    <span v-if="dueBeforeIssue" class="err block" role="alert">Can't be before the issue date.</span>
                </div>
                <div class="fact">
                    <label for="guest-po" class="tag">PO number</label>
                    <input id="guest-po" v-model="form.po_number" class="field" maxlength="60" placeholder="Optional" />
                </div>
                <div class="due">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-semibold">Amount due</span>
                        <span class="pick">
                            {{ form.currency }}
                            <select id="guest-currency" v-model="form.currency" aria-label="Currency">
                                <option v-for="code in currencyChoices" :key="code">{{ code }}</option>
                            </select>
                        </span>
                    </div>
                    <NumberFlow
                        class="num leading-none font-bold tracking-tight"
                        :class="money(balance).length > 13 ? 'text-base' : 'text-[26px]'"
                        :value="balance"
                        locales="en-CA"
                        :format="{ style: 'currency', currency: currencyCode(form.currency) }"
                    />
                    <span v-if="mode === 'yours' && form.due_date" class="block pt-1 text-sm text-(--on-navy-text) max-lg:hidden"
                        >Due {{ formatDate(form.due_date) }}</span
                    >
                </div>
            </div>

            <div class="grid12 line head" :class="{ taxed: taxColumn }">
                <span class="what">Description</span>
                <span class="pick">
                    {{ quantityLabels[form.quantity_label] ?? 'Qty' }}
                    <select v-model="form.quantity_label" aria-label="Charge by" data-test="quantity-label">
                        <option v-for="(label, value) in quantityLabels" :key="value" :value="value">{{ label }}</option>
                    </select>
                </span>
                <span>Rate</span>
                <span v-if="taxColumn" class="max-lg:hidden" :style="showOverrides ? { textAlign: 'left' } : {}">Tax</span>
                <span>Amount</span>
            </div>
            <div v-for="(item, index) in form.items" :key="item.key" class="grid12 line" :class="{ taxed: taxColumn }">
                <div class="what">
                    <input
                        :id="`guest-item-${item.key}`"
                        v-model="item.description"
                        class="field"
                        :data-demo="index ? undefined : 'description'"
                        :placeholder="index ? 'e.g. Design services' : hint('description', 'e.g. Design services')"
                        :aria-label="`Description, line ${index + 1}`"
                        required
                        maxlength="300"
                    />
                    <button
                        v-if="form.items.length > 1"
                        class="remove"
                        type="button"
                        :aria-label="`Remove line item ${index + 1}`"
                        @click="form.items.splice(index, 1)"
                    >
                        <Trash2 class="ic" aria-hidden="true" />
                    </button>
                </div>
                <input
                    v-model.number="item.quantity"
                    type="number"
                    inputmode="decimal"
                    min=".01"
                    max="100000"
                    step=".01"
                    class="field num"
                    placeholder="1"
                    :aria-label="`${quantityLabels[form.quantity_label] ?? 'Qty'}, line ${index + 1}`"
                    required
                />
                <input
                    v-model.number="item.rate"
                    type="number"
                    inputmode="decimal"
                    min="0"
                    max="1000000"
                    step=".01"
                    class="field num"
                    :data-demo="index ? undefined : 'rate'"
                    :placeholder="index ? '0.00' : hint('rate', '0.00')"
                    :aria-label="`Rate, line ${index + 1}`"
                    required
                />
                <select v-if="showOverrides" v-model="item.tax_code" class="field by-line" :aria-label="`Tax for line ${index + 1}`">
                    <option :value="null">Invoice tax</option>
                    <option v-for="(tax, code) in availableTaxes" :key="code" :value="code">{{ tax.label }}</option>
                </select>
                <div v-else-if="hasTax" class="sum tax max-lg:hidden">{{ taxName(items[index].tax_code) }}</div>
                <div class="num sum">{{ money(totals.lines[index] ?? 0) }}</div>
            </div>
            <div class="adds mt-2">
                <button class="add" type="button" :disabled="form.items.length >= 30" @click="addItem">Add line item</button>
                <button type="button" class="add plain" :aria-expanded="showOverrides" @click="showOverrides = !showOverrides">
                    {{ showOverrides ? 'Hide tax per line' : 'Tax per line' }}
                </button>
                <p v-if="form.items.length === 30" class="text-xs text-slate-500">30 line items per invoice.</p>
            </div>

            <div class="totals">
                <div class="row">
                    <span>Subtotal</span><span class="num val">{{ money(totals.subtotal) }}</span>
                </div>
                <div v-if="opened.has('discount')" class="row">
                    <label for="guest-discount">Discount</label>
                    <span class="pair">
                        <input
                            id="guest-discount"
                            v-model.number="form.discount"
                            data-optional="discount"
                            type="number"
                            inputmode="decimal"
                            min="0"
                            :max="form.discount_type === 'amount' ? 10000000 : 100"
                            step=".01"
                            class="field num"
                            placeholder="0"
                        />
                        <select v-model="form.discount_type" class="field" aria-label="Discount type">
                            <option value="percent">%</option>
                            <option value="amount">{{ currencySymbol(form.currency) }}</option>
                        </select>
                    </span>
                    <span class="num val">{{ totals.discount ? '−' : '' }}{{ money(totals.discount) }}</span>
                </div>
                <div class="row">
                    <label for="guest-tax">Tax</label>
                    <select id="guest-tax" v-model="invoiceTax" class="field min-w-0" data-test="invoice-tax">
                        <option v-for="(tax, code) in availableTaxes" :key="code" :value="code">{{ tax.label }}</option>
                    </select>
                    <span v-if="singleTax" class="num val">{{ money(totals.taxes[0]?.amount ?? 0) }}</span>
                </div>
                <div v-if="customTax" class="row">
                    <span></span>
                    <input v-model="form.tax_name" class="field min-w-0 flex-1" maxlength="40" placeholder="Tax name" aria-label="Custom tax name" />
                    <span class="percent"
                        ><input
                            v-model.number="form.tax_percent"
                            type="number"
                            inputmode="decimal"
                            min=".001"
                            max="100"
                            step=".001"
                            class="field num"
                            placeholder="0"
                            aria-label="Custom tax rate, percent"
                            required
                    /></span>
                </div>
                <template v-if="!singleTax">
                    <div v-for="t in totals.taxes" :key="t.label" class="row">
                        <span>{{ t.label }}</span><span class="num val">{{ money(t.amount) }}</span>
                    </div>
                </template>
                <div v-if="opened.has('shipping')" class="row">
                    <label for="guest-shipping">Shipping</label>
                    <input
                        id="guest-shipping"
                        v-model.number="form.shipping"
                        data-optional="shipping"
                        type="number"
                        inputmode="decimal"
                        min="0"
                        max="10000000"
                        step=".01"
                        class="field num end"
                        placeholder="0.00"
                    />
                </div>
                <div class="row strong">
                    <span>Total</span><span class="num val">{{ money(totals.total) }}</span>
                </div>
                <template v-if="opened.has('amount_paid')">
                    <div class="row">
                        <label for="guest-paid">Amount paid</label>
                        <input
                            id="guest-paid"
                            v-model.number="form.amount_paid"
                            data-optional="amount_paid"
                            type="number"
                            inputmode="decimal"
                            min="0"
                            :max="taxes.total"
                            step=".01"
                            class="field num end"
                            :class="overpaid && 'field-err'"
                            placeholder="0.00"
                            :aria-invalid="overpaid"
                            aria-describedby="guest-paid-help"
                        />
                    </div>
                    <span id="guest-paid-help" :class="overpaid ? 'err block text-right' : 'sr-only'">{{
                        overpaid ? 'More than the invoice total.' : 'Shows a balance due on the invoice.'
                    }}</span>
                    <div v-if="paid > 0" class="row strong balance">
                        <span>Balance due</span><span class="num val">{{ money(balance) }}</span>
                    </div>
                </template>
                <div class="adds">
                    <button
                        v-for="field in closedIn('totals')"
                        :key="field.key"
                        type="button"
                        class="add"
                        :aria-label="`Add ${field.label.replace('Add ', '')}`"
                        :data-test="`add-${field.key}`"
                        @click="openField(field.key)"
                    >
                        {{ field.label }}
                    </button>
                </div>
            </div>

            <div class="footer">
                <div v-if="opened.has('notes')">
                    <label for="guest-notes" class="tag">Notes</label>
                    <textarea
                        id="guest-notes"
                        v-model="form.notes"
                        data-optional="notes"
                        class="field"
                        rows="2"
                        maxlength="2000"
                        placeholder="Thank you for your business"
                    />
                </div>
                <div v-if="opened.has('terms')">
                    <label for="guest-pay" class="tag">Payment details</label>
                    <textarea
                        id="guest-pay"
                        v-model="form.terms"
                        data-optional="terms"
                        class="field"
                        rows="2"
                        maxlength="2000"
                        placeholder="How your client should pay you"
                    />
                </div>
                <div class="adds sm:col-span-2">
                    <button
                        v-for="field in closedIn('footer')"
                        :key="field.key"
                        type="button"
                        class="add"
                        :aria-label="`Add ${field.label.replace('Add ', '')}`"
                        :data-test="`add-${field.key}`"
                        @click="openField(field.key)"
                    >
                        {{ field.label }}
                    </button>
                </div>
            </div>
        </form>

        <!-- The pretend cursor that fills in the example, then hands over -->
        <div
            v-if="mode !== 'yours' && cursor.shown"
            class="cursor"
            :class="mode"
            :style="{ transform: `translate(${cursor.x}px, ${cursor.y}px)` }"
            aria-hidden="true"
        >
            <svg viewBox="0 0 24 24" width="26" height="26">
                <path d="M4 2.5 20 11l-7 2.2L9.6 20z" fill="var(--navy)" stroke="white" stroke-width="1.8" stroke-linejoin="round" />
            </svg>
            <span>{{ mode === 'invite' ? 'Your turn' : 'Example' }}</span>
        </div>

        <!-- Always in reach while you type: what it comes to, the preview, saving it, and the PDF -->
        <div v-show="showDock" class="dock" :class="{ shown: showDock }">
            <p v-if="error" role="alert" class="pb-2 text-sm font-medium text-destructive">{{ error }}</p>
            <div class="flex items-center gap-2">
                <div class="min-w-0 flex-1 max-sm:hidden">
                    <span class="block text-xs text-muted-foreground">Amount due</span>
                    <strong class="num block truncate text-[19px] leading-tight font-semibold">{{ money(balance) }}</strong>
                </div>
                <button type="button" class="btn-duo quiet" data-test="open-preview" @click="openPreview">
                    <Eye class="ic" aria-hidden="true" />Preview
                </button>
                <button type="button" class="btn-duo quiet" aria-label="Save for later" data-test="save-for-later" @click="saveForLater">
                    <Bookmark class="ic" aria-hidden="true" />Save<span class="-ml-1 max-sm:hidden">for later</span>
                </button>
                <button class="btn-duo max-sm:flex-1" type="submit" form="guest-invoice-form" :disabled="busy" :aria-busy="busy" data-test="download">
                    <Download class="ic" aria-hidden="true" />{{ busy ? 'Preparing…' : 'Download PDF' }}
                </button>
            </div>
        </div>

        <dialog id="guest-preview-sheet" ref="previewSheet" class="preview-sheet" aria-label="Invoice preview" @click.self="previewSheet?.close()">
            <div class="flex h-full flex-col">
                <div class="min-h-0 flex-1 overflow-y-auto py-4 outline-none" tabindex="-1" autofocus @click.self="previewSheet?.close()">
                    <div class="page" :style="{ zoom: previewZoom }"><InvoicePaper v-bind="preview" class="sheet-paper" /></div>
                </div>
                <div class="bar">
                    <button type="button" class="btn-duo quiet" @click="previewSheet?.close()">
                        <X class="ic" aria-hidden="true" />Keep editing
                    </button>
                    <button type="button" class="btn-duo max-sm:flex-1" :disabled="busy" :aria-busy="busy" @click="downloadIfComplete">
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
        <h2 id="guest-signup-heading" class="text-xl font-semibold outline-none" tabindex="-1" autofocus>
            {{ promptFor === 'save' ? 'Save it now, send it later' : 'Your PDF is ready' }}
        </h2>
        <p id="guest-signup-description" class="mt-2 text-sm text-muted-foreground">
            <template v-if="promptFor === 'save'"
                >Create a free account or sign in, and this invoice comes with you. You can email it to your client from there with the free 30-day
                trial, no card needed.</template
            >
            <template v-else>Save this invoice and find it later: create a free account, and the invoices in this browser come with you.</template>
        </p>
        <div class="mt-6 grid gap-3">
            <Link :href="register().url" class="btn-duo">Create a free account</Link>
            <Link :href="login().url" class="btn-duo quiet">Sign in</Link>
            <form method="dialog">
                <button type="submit" class="btn-ghost h-11 w-full rounded-full!">
                    {{ promptFor === 'save' ? 'Keep editing' : 'Continue without an account' }}
                </button>
            </form>
        </div>
    </dialog>
</template>

<style scoped>
/* The invoice itself: white paper day and night, like the PDF */
.paper {
    --foreground: var(--paper-ink);
    --muted-foreground: var(--paper-quiet);
    --ring: var(--paper-ring);
    --destructive: var(--paper-red);
    --pad: 18px;
    position: relative;
    max-width: 1000px;
    margin-inline: auto;
    padding: 20px var(--pad) 18px;
    overflow: clip;
    border-radius: 14px;
    background: var(--paper);
    box-shadow: var(--shadow-lg);
    color: var(--paper-ink);
    color-scheme: light;
    font-size: 16px;
    scroll-margin-top: 12px;
}
/* Type: labels 14px bold and dark, what's filled in 16px regular and softer, totals 18px. Nothing in between.
   One grid for the whole invoice: every box starts and ends on one of its 12 columns, and every field is as tall as the next */
.grid12 {
    display: grid;
    grid-template-columns: repeat(12, minmax(0, 1fr));
    gap: 12px;
    align-items: start;
}
.grid12 > * {
    min-width: 0;
}
.paper .field {
    min-height: 44px;
    padding: 8px 10px;
    border: 1px solid var(--paper-line);
    border-radius: 8px;
    background-color: var(--paper);
    color: var(--paper-text);
    font-size: 16px;
    font-weight: 400;
    line-height: 26px;
    transition:
        border-color var(--dur-fast),
        background-color var(--dur-fast);
}
.paper .field::placeholder {
    color: var(--paper-quiet);
    font-weight: 400;
}
@media (hover: hover) {
    .paper .field:hover {
        border-color: var(--paper-line-hover);
    }
}
.paper .field:focus {
    border-color: var(--ring);
    background-color: var(--paper-soft);
    box-shadow: none;
}
.paper.example .field::placeholder {
    color: var(--paper-text);
}
.paper .field.invite {
    border-color: var(--accent-edge);
    box-shadow: 0 0 0 4px color-mix(in srgb, var(--accent-edge) 22%, transparent);
}
.paper.tried .field:user-invalid,
.paper .field.field-err {
    border-color: var(--destructive);
    background-color: var(--paper-red-soft);
}
.paper .field + .field:not(.line > *, .pair > *),
.tag:not(:first-child) {
    margin-top: 8px;
}
.paper input.num {
    text-align: right;
}
.paper input[type='number'] {
    appearance: textfield;
}
.paper input[type='number']::-webkit-inner-spin-button {
    display: none;
}
.paper textarea.field {
    display: block;
    resize: none;
    field-sizing: content;
}
.paper select.field {
    padding-right: 28px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    cursor: pointer;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%235b6b85' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
    background-position: right 9px center;
    background-size: 15px;
    background-repeat: no-repeat;
}
.paper input[type='date']::-webkit-calendar-picker-indicator {
    width: 16px;
    margin-inline-start: 0;
    padding: 0;
    opacity: 0.55;
    cursor: pointer;
}
.paper input[type='date']::-webkit-date-and-time-value {
    text-align: left;
}
.paper input[type='date'] {
    padding-right: 8px;
}
.paper input[type='date'].blank:not(:focus) {
    color: var(--paper-quiet);
    letter-spacing: -0.04em; /* the hint is wider than a date */
}
/* iPhones show nothing at all in an empty date box */
@supports (-webkit-touch-callout: none) {
    .blank::before {
        content: 'Optional';
        position: absolute; /* or the box grows a line */
        letter-spacing: normal;
    }
}
/* The smallest phones have no room for the icon beside the date; tapping the field opens the calendar anyway */
@media (max-width: 24rem) {
    .paper input[type='date']::-webkit-calendar-picker-indicator {
        display: none;
    }
}
/* A small label that opens a list. The real select lies over it, at 16px so iPhones don't zoom in. */
.pick {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    min-height: 30px;
    padding-inline: 9px 7px;
    border: 1px solid transparent;
    border-radius: 7px;
    font-weight: 600;
}
.pick::after {
    content: '';
    width: 6px;
    height: 6px;
    margin: -3px 2px 0;
    border: solid currentcolor;
    border-width: 0 2px 2px 0;
    transform: rotate(45deg);
}
.pick select {
    position: absolute;
    inset: 0;
    width: 100%;
    appearance: none;
    border: 0;
    border-radius: inherit;
    outline: none;
    background: none;
    color: transparent;
    font-size: 16px;
    cursor: pointer;
}
.pick option {
    color: var(--paper-ink);
}
/* Browsers that can style the open list get one that matches the invoice; the rest keep their own */
@supports (appearance: base-select) {
    .paper select,
    .paper select::picker(select) {
        appearance: base-select;
    }
    .paper select::picker-icon {
        display: none;
    }
    .paper select::picker(select) {
        margin-block: 6px;
        padding: 5px;
        border: 1px solid var(--paper-line);
        border-radius: 12px;
        background: var(--paper);
        box-shadow: var(--shadow-lg);
    }
    .paper option {
        padding: 8px 10px;
        border-radius: 8px;
        color: var(--paper-ink);
        font-size: 14.5px;
        font-weight: 500;
    }
    .paper option:is(:hover, :focus) {
        outline: none;
        background: var(--paper-tint);
    }
    .paper option:checked {
        color: var(--paper-link);
        font-weight: 600;
    }
    .paper option::checkmark {
        order: 1;
        margin-left: auto;
    }
}
.logo {
    display: grid;
    place-items: center;
    min-width: 52px;
    height: 52px;
    border-radius: 13px;
    color: var(--paper-ring);
    font-size: 18px;
    font-weight: 700;
    cursor: pointer;
}
.logo:not(:has(img), .empty) {
    background: var(--navy);
    color: white;
}
.logo.empty {
    background: var(--paper-tint);
}
.logo:focus-within {
    outline: 2px solid var(--ring);
    outline-offset: 2px;
}
.tag {
    display: block;
    margin-bottom: 5px;
    color: var(--foreground);
    font-size: 14px;
    line-height: 18px;
    font-weight: 600;
}
.adds {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    column-gap: 20px;
}
.add {
    min-height: 40px;
    border-radius: 4px;
    color: var(--paper-link);
    font-size: 14px;
    font-weight: 600;
    white-space: nowrap;
}
.add:not(.plain)::before {
    content: '+ ';
}
.add:hover {
    text-decoration: underline;
    text-underline-offset: 4px;
}
.add:focus-visible {
    outline: 2px solid var(--ring);
}
.add:disabled {
    opacity: 0.5;
}

/* Phones: logo on the left half, the title and number on the right half, then who it's from */
.brand {
    grid-column: span 6;
    grid-row: span 2;
}
.side {
    grid-column: 7 / -1;
    text-align: right;
}
.title {
    font-size: 30px;
    font-weight: 700;
    line-height: 1;
    letter-spacing: -0.025em;
}
.party,
.due {
    grid-column: 1 / -1;
}
.fact {
    grid-column: span 6;
}
/* Edge to edge, so what's inside lines up with everything above and below it */
.facts {
    margin: 12px calc(-1 * var(--pad)) 0;
    padding: 16px var(--pad);
    border-block: 1px solid var(--paper-line);
    background: var(--paper-soft);
}
.due {
    grid-column: 1 / -1;
}
.due {
    padding: 10px 11px 12px;
    border-radius: 8px;
    background: var(--navy);
    color: white;
}
.due .pick {
    margin-right: -4px;
    background: var(--on-navy);
    font-size: 14px;
}
.due .pick:focus-within {
    border-color: white;
}

/* Phones: the description on its own line, the numbers under their headings */
.line {
    position: relative;
    row-gap: 8px;
    padding: 10px 0;
    border-bottom: 1px solid var(--paper-line);
}
.line > * {
    grid-column: span 4;
}
/* Phones: two rows, like each item below it */
.line.head {
    align-items: center;
    row-gap: 2px;
    min-height: 44px;
    margin-top: 18px;
    padding: 10px 0 6px;
    border: 0;
    border-radius: 8px;
    background: var(--navy);
    color: white;
    font-size: 14px;
    font-weight: 600;
}
.line.head > span:not(.pick) {
    padding-inline: 11px;
}
.line.head > span:not(:first-child) {
    text-align: right;
}
.line.head .pick {
    justify-self: end;
    margin-right: 4px;
    background: var(--on-navy);
}
.line.head .pick:focus-within {
    border-color: white;
}
/* Phones: under the description, above the numbers */
.line > .by-line {
    grid-column: 1 / -1;
    justify-self: start;
    order: -1;
}
/* Inside the end of the description box, so that box stays as wide as the others */
.remove {
    position: absolute;
    top: 0;
    right: 0;
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    border-radius: 8px;
    color: var(--paper-quiet);
    cursor: pointer;
}
.what:has(.remove) .field {
    padding-right: 44px;
}
.remove:hover {
    color: var(--destructive);
}
.remove:focus-visible {
    outline: 1px solid var(--ring);
}
.line > .what {
    position: relative;
    grid-column: 1 / -1;
    order: -1;
}
.sum {
    padding: 9px 11px 0 0;
    color: var(--paper-text);
    line-height: 26px;
    text-align: right;
    word-break: break-word;
}

.sum.tax {
    word-break: normal;
}

.totals {
    display: grid;
    --third: calc((100% - 24px) / 3);
    --name: 62px;
    gap: 8px;
    margin-top: 12px;
}
/* A name, sometimes something to choose, and the amount in one straight column */
.row {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 34px;
    color: var(--foreground);
}
.row > :first-child {
    font-size: 14px;
    font-weight: 600;
}
/* What you choose starts at the same place in each row, and a list is only as wide as its text */
.row:has(.field:not(.end)) > :first-child {
    flex: 0 0 var(--name);
}
.row > .field:not(.end),
.line > .by-line {
    max-width: 100%;
}
.row > select,
.line > .by-line {
    width: auto;
    field-sizing: content;
}
.row > .percent {
    flex: 0 0 var(--third);
}
.val {
    margin-left: auto;
    padding-right: 11px;
    color: var(--paper-text);
    text-align: right;
}
.paper .end {
    width: var(--third);
    margin-left: auto;
}
.percent {
    position: relative;
}
.percent .field {
    padding-right: 30px;
}
.percent::after {
    content: '%';
    position: absolute;
    top: 50%;
    right: 11px;
    translate: 0 -50%;
}
.pair {
    display: flex;
    width: 140px;
}
.paper .pair input {
    min-width: 0;
    border-radius: 8px 0 0 8px;
}
.paper .pair select {
    flex: 0 0 58px;
    margin-left: -1px;
    border-radius: 0 8px 8px 0;
}
.paper .pair .field:is(:hover, :focus) {
    z-index: 1;
}
.row.strong {
    min-height: 44px;
    margin-top: 4px;
    border-top: 1px solid var(--paper-line);
    color: var(--foreground);
}
.row.strong > * {
    color: var(--foreground);
    font-size: 18px;
    font-weight: 700;
}
.row.balance {
    border: 0;
    border-radius: 8px;
    padding-left: 11px;
    background: var(--paper-total);
}
.footer {
    display: grid;
    gap: 12px;
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid var(--paper-line);
}

/* The example's cursor, the invitation, and the label on the invoice */
.cursor {
    position: absolute;
    top: 0;
    left: 0;
    z-index: 15;
    pointer-events: none;
    transition: transform var(--dur-slow) var(--ease-out);
}
.cursor span {
    display: block;
    margin: -4px 0 0 18px;
    padding: 5px 12px;
    border-radius: 4px 14px 14px;
    background: var(--navy);
    box-shadow: var(--shadow-md);
    color: white;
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
.dock {
    position: fixed;
    inset: auto 0 0;
    z-index: 20;
    padding: 10px 16px max(10px, env(safe-area-inset-bottom));
    border-top: 1px solid var(--border);
    background: color-mix(in srgb, var(--card) 94%, transparent);
    backdrop-filter: blur(12px);
    box-shadow: var(--shadow-bar);
}
/* Phones: the 44px links already leave air below them, so sections sit closer */
@media (max-width: 63.99rem) {
    .adds {
        margin-bottom: -10px;
    }
    .facts {
        padding-block: 12px;
    }
    .line.head {
        margin-top: 14px;
    }
    .footer:not(:has(.field)) {
        margin-top: 0;
        padding-top: 0;
        border-top: 0;
    }
}
/* While the phone's keyboard is open the bar would float over the fields */
@media (pointer: coarse) and (max-width: 63.99rem) {
    .guest-editor:has(.paper :is(input:not([type='date'], [type='file']), textarea):focus) .dock {
        visibility: hidden;
    }
}
.preview-sheet {
    width: 100%;
    max-width: none;
    height: 100dvh;
    max-height: none;
    margin: 0;
    border: 0;
    background: var(--page);
    color: var(--foreground);
}
.preview-sheet[open] {
    animation: slide-up var(--dur-slow) var(--ease-out);
}
/* A letter-size sheet, like the PDF */
.page {
    width: 640px;
    margin-inline: auto;
}
.page :deep(.sheet-paper) {
    min-height: 828px;
    --pad: 40px;
    padding-top: 46px;
    border-radius: 4px;
}
.bar {
    display: flex;
    justify-content: center;
    gap: 8px;
    padding: 10px 16px max(10px, env(safe-area-inset-bottom));
    border-top: 1px solid var(--border);
    background: var(--card);
}

@media (min-width: 40rem) {
    .paper {
        --pad: 44px;
        padding: 40px var(--pad) 32px;
    }
    .footer {
        grid-template-columns: 1fr 1fr;
    }
    /* A floating bar instead of one stuck to the edges */
    .dock {
        inset: auto 0 20px;
        width: min(700px, 100% - 32px);
        margin-inline: auto;
        padding: 10px 10px 10px 22px;
        border: 1px solid var(--border);
        border-radius: 22px;
        box-shadow: var(--shadow-lg);
    }
}
@media (min-width: 64rem) {
    .brand {
        grid-column: span 8;
        grid-row: auto;
    }
    .side {
        grid-column: 9 / -1;
    }
    .title {
        align-self: center;
        font-size: 40px;
    }
    .from {
        grid-row: 2;
    }
    .party {
        grid-column: span 4;
    }
    .facts {
        grid-template-rows: auto 1fr;
    }
    .facts > .party {
        grid-row: span 2;
    }
    .fact {
        grid-column: span 2;
    }
    .fact:nth-child(4) {
        grid-column: 5 / span 2;
    }
    /* As tall as the two rows of boxes beside it */
    .due {
        grid-area: 1 / 9 / span 2 / -1;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        min-height: 146px;
    }
    .line > * {
        grid-column: span 2;
    }
    .line.head {
        padding: 0;
    }
    .line > .what {
        position: static;
        grid-column: span 6;
        order: 0;
    }
    .line.taxed > .what {
        grid-column: span 4;
    }
    .line > .by-line {
        grid-column: span 2;
        order: 0;
    }
    /* At the end of the line, in the paper's margin, so the amounts stay lined up */
    .remove {
        top: 10px;
        right: -40px;
        width: 36px;
    }
    .what:has(.remove) .field {
        padding-right: 10px;
    }
    /* The right half, on the same columns as the lines above */
    .totals {
        --name: var(--third);
        margin-left: calc(50% + 6px);
    }
    .pair {
        width: var(--third);
    }
}
@media (max-width: 39.999rem) {
    /* Phones: small labels under the icons leave Download the room it needs */
    .dock .quiet {
        flex-direction: column;
        gap: 3px;
        width: 62px;
        padding-inline: 0;
        border-radius: 18px;
        font-size: 12.5px;
    }
    .dock .btn-duo:not(.quiet) {
        padding-inline: 10px;
    }
    .dock .quiet .ic {
        width: 19px;
        height: 19px;
    }
}
@media (max-width: 63.999rem) {
    .paper .field {
        scroll-margin-bottom: 7rem;
    }
    .add {
        min-height: 44px;
    }
}
</style>
