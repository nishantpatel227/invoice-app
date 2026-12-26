<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { DropdownMenuRoot, DropdownMenuTrigger, DropdownMenuPortal, DropdownMenuContent, DropdownMenuItem } from 'reka-ui';
import { Check, CircleAlert, Eye, Info, LoaderCircle, Send, Trash2 } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ClientPicker from './ClientPicker.vue';
import StepInput from './StepInput.vue';
import InvoicePaper from './InvoicePaper.vue';
import Modal from '@/Components/ui/Modal.vue';
import { isShortcut } from '@/lib/keys';
import { currencySymbol, formatMoney } from '@/lib/money';
import { addDays, formatDate, toISODate, today } from '@/lib/dates';
import { calculateTotals, num } from '@/lib/totals';
import { quantityLabels } from '@/lib/status';
import { useCan, usePlanFeature } from '@/lib/can';
import { openUpgrade } from '@/lib/plan';
import { initials } from '@/lib/utils';
import { toast } from '@/lib/toast';
import invoiceRoutes from '@/routes/invoices';
import estimateRoutes from '@/routes/estimates';
import businessRoutes from '@/routes/business';
import clientsRoutes from '@/routes/clients';
import productsRoutes from '@/routes/products';
import type { Product } from '@/types';
import type { EditorProps } from '@/types/documents';

const props = withDefaults(defineProps<EditorProps & { kind?: 'invoice' | 'estimate' }>(), {
    kind: 'invoice',
    invoice: null,
    usedNumbers: () => [],
    clientId: null,
    products: () => [],
    taxCodes: () => ({}),
    taxByProvince: () => ({}),
    provinces: () => ({}),
    business: null,
    defaults: () => ({}),
});

type Item = {
    id: number | null;
    description: string;
    quantity: number | string;
    rate: number | string;
    tax_code: string | null;
    product_id: number | null;
    /** Kept so a billed expense stays billed when its line is removed and brought back */
    expense_id?: number | null;
};
type SaveState = 'new' | 'dirty' | 'saving' | 'saved' | 'error' | 'local';
type FormData = {
    client_id: number | null;
    to_name: string;
    to_email: string;
    to_address: string;
    ship_to: string;
    invoice_number: string;
    date: string;
    due_date: string | null;
    valid_until: string | null;
    payment_terms: string;
    po_number: string;
    discount: number | string;
    discount_type: 'percent' | 'amount';
    tax_percent: number | string;
    tax_name: string;
    shipping: number | string;
    deposit: number | string;
    deposit_type: 'percent' | 'amount';
    quantity_label: string;
    notes: string;
    terms: string;
    status: string;
    items: Item[];
};

const can = useCan();
const isEstimate = computed(() => props.kind === 'estimate');
const noun = computed(() => (isEstimate.value ? 'estimate' : 'invoice'));
const Noun = computed(() => (isEstimate.value ? 'Estimate' : 'Invoice'));
const amountLabel = computed(() => (isEstimate.value ? 'Estimate total' : 'Amount due'));
const docRoutes = computed(() => (isEstimate.value ? estimateRoutes : invoiceRoutes));
const isEdit = computed(() => !!props.invoice);
const isDraft = computed(() => !props.invoice || props.invoice.status === 'draft');

// ---- Payment terms ----
const termsDays = Number(props.defaults.terms_days ?? 14);
// The common terms, the same in both editors; a business whose default is something else (e.g. 45 days) sees it too
const COMMON_TERMS = [7, 14, 30];
const TERMS = [
    { value: '0', label: 'Due on receipt' },
    ...COMMON_TERMS.concat(COMMON_TERMS.includes(termsDays) || termsDays === 0 ? [] : [termsDays])
        .sort((a, b) => a - b)
        .map((d) => ({ value: String(d), label: `Net ${d}` })),
    { value: 'custom', label: 'Custom date' },
];

// ---- Tax: one for the invoice, like the free editor (#154); "Tax per line" gives each line its own.
// A new invoice starts with the client's province rate, else the business default ----
const taxOptions = computed(() => Object.entries(props.taxCodes).map(([value, t]) => ({ value, label: t.label })));
const provinceCode = (text: unknown) => {
    const t = String(text ?? '').trim();
    if (!t) return null;
    const code = t.toUpperCase();
    if (props.taxByProvince[code]) return code;
    return Object.entries(props.provinces).find(([, name]) => name.toLowerCase() === t.toLowerCase())?.[0] ?? null;
};
const client = computed(() => (billMode.value === 'client' ? (props.clients.find((c) => c.id === form.client_id) ?? null) : null));
const defaultTax = computed(() => {
    const c = client.value;
    const code = provinceCode(c?.billing_state);
    const country = String(c?.billing_country ?? '')
        .trim()
        .toLowerCase();
    if (c && country && !['canada', 'ca'].includes(country)) return 'none'; // exports outside Canada are usually zero-rated
    return (code && props.taxByProvince[code]) || props.defaults.tax_code || 'none';
});

const blankItem = (tax: string | null = null): Item => ({
    id: null,
    description: '',
    quantity: 1,
    rate: '',
    tax_code: tax ?? invoiceTax.value ?? defaultTax.value,
    product_id: null,
});

function initialState(): FormData {
    const inv = props.invoice;
    if (!inv) {
        return {
            client_id: props.clientId,
            to_name: '',
            to_email: '',
            to_address: '',
            ship_to: '',
            invoice_number: props.nextInvoiceNumber ?? '',
            date: today(),
            due_date: isEstimate.value ? null : toISODate(addDays(today(), termsDays)),
            valid_until: isEstimate.value ? toISODate(addDays(today(), 30)) : null,
            payment_terms: termsDays === 0 ? 'Due on receipt' : `Net ${termsDays}`,
            po_number: '',
            discount: 0,
            discount_type: 'percent',
            tax_percent: 0,
            tax_name: '',
            shipping: 0,
            deposit: 0,
            deposit_type: 'percent',
            quantity_label: 'qty',
            notes: props.defaults.notes ?? '',
            terms: props.defaults.terms ?? '',
            status: 'draft',
            items: [{ id: null, description: '', quantity: 1, rate: '', tax_code: null, product_id: null }],
        };
    }
    return {
        client_id: inv.client_id,
        to_name: inv.to_name ?? '',
        to_email: inv.to_email ?? '',
        to_address: inv.to_address ?? '',
        ship_to: inv.ship_to ?? '',
        invoice_number: inv.invoice_number,
        date: inv.date ?? today(),
        due_date: inv.due_date ?? '',
        valid_until: inv.valid_until ?? '',
        payment_terms: inv.payment_terms ?? '',
        po_number: inv.po_number ?? '',
        discount: inv.discount ?? 0,
        discount_type: inv.discount_type === 'amount' ? 'amount' : 'percent',
        tax_percent: inv.tax_percent ?? 0,
        tax_name: inv.tax_name ?? '',
        shipping: inv.shipping ?? 0,
        deposit: inv.deposit ?? 0,
        deposit_type: inv.deposit_type === 'amount' ? 'amount' : 'percent',
        quantity_label: inv.quantity_label ?? 'qty',
        notes: inv.notes ?? '',
        terms: inv.terms ?? '',
        status: inv.status,
        items: inv.items?.length
            ? inv.items.map((i) => ({
                  id: i.id ?? null,
                  description: i.description,
                  quantity: i.quantity,
                  rate: i.rate,
                  tax_code: i.tax_code ?? null,
                  product_id: i.product_id ?? null,
                  expense_id: i.expense_id ?? null,
              }))
            : [blankItem()],
    };
}

const form = useForm<FormData>(initialState());

// Bill a saved client, or type who it's for (one-off jobs, or before adding them as a client)
const billMode = ref<'client' | 'typed'>(form.client_id || (props.clients.length && !form.to_name) ? 'client' : 'typed');
async function billTo(mode: 'client' | 'typed') {
    billMode.value = mode;
    await nextTick();
    if (mode === 'typed') document.getElementById('e-to-name')?.focus();
}
const hasBillTo = computed(() => (billMode.value === 'client' ? !!form.client_id : !!form.to_name.trim()));
// The invoice's tax: what every line has, unless "Tax per line" is open. Null on older invoices that used one
// rate for everything, until a tax is chosen.
const invoiceTax = ref<string | null>(null);
const showOverrides = ref(false);
function syncTax() {
    const codes = [...new Set(form.items.map((i) => i.tax_code).filter(Boolean))] as string[];
    invoiceTax.value = codes[0] ?? null;
    showOverrides.value = codes.length > 1 || (codes.length === 1 && form.items.some((i) => !i.tax_code));
}
// A new document starts with the default, once the client (and so the province) is known
if (!props.invoice) form.items.forEach((i) => (i.tax_code = defaultTax.value));
syncTax();

// Choosing the invoice's tax sets it on every line, or with per-line tax open, on the lines that had the old one
function setInvoiceTax(now: string) {
    const before = invoiceTax.value;
    invoiceTax.value = now;
    form.items.forEach((i) => {
        if (!showOverrides.value || !i.tax_code || i.tax_code === before) i.tax_code = now;
    });
}
// Changing the client on a new document moves the invoice's tax to the new default, if it was still the old one
watch(defaultTax, (now, before) => {
    if (!isEdit.value && invoiceTax.value === before) setInvoiceTax(now);
});
// Closing per-line tax puts every line back on the invoice's tax, so nothing differs out of sight
function toggleOverrides() {
    showOverrides.value = !showOverrides.value;
    if (!showOverrides.value && invoiceTax.value) form.items.forEach((i) => (i.tax_code = invoiceTax.value));
}

// The invoice's own rate: for lines set to "Custom rate" (VAT, US sales tax…). Older invoices used one tax
// for the whole invoice; they keep it until a line gets its own.
const usesCustomTax = computed(() => form.items.some((i) => i.tax_code === 'custom'));
// The first line set to "Custom rate" brings in the business's default rate and name
watch(
    usesCustomTax,
    (on) => {
        if (!on || num(form.tax_percent) > 0) return;
        form.tax_percent = props.defaults.tax_percent ?? '';
        form.tax_name = form.tax_name || props.defaults.tax_name || '';
    },
    { immediate: true },
);
const legacyTax = computed(() => (form.items.some((i) => i.tax_code) ? 0 : num(form.tax_percent)));
const invoiceRate = computed(() => (usesCustomTax.value || !form.items.some((i) => i.tax_code) ? num(form.tax_percent) : 0));

// Terms select ↔ payment_terms text + due date
const termsChoice = ref(TERMS.find((t) => t.label === form.payment_terms)?.value ?? (form.due_date ? 'custom' : String(termsDays)));
watch([termsChoice, () => form.date], ([choice]) => {
    if (isEstimate.value) return;
    if (choice === 'custom') {
        form.payment_terms = 'Custom';
        return;
    }
    form.payment_terms = TERMS.find((t) => t.value === choice)?.label ?? '';
    form.due_date = toISODate(addDays(form.date || today(), Number(choice)));
});

// ---- Totals (the server works them out again when saving) ----
// Same rule as InvoiceWriter::currencyFor
const currency = computed(() => {
    const saved = props.invoice;
    const clientId = billMode.value === 'client' ? form.client_id : null;
    if (saved?.currency && (!clientId || (clientId === saved.client_id && saved.status !== 'draft'))) return saved.currency;
    const code = client.value?.currency ?? '';
    return /^[A-Za-z]{3}$/.test(code) ? code.toUpperCase() : props.defaults.currency || 'CAD';
});
const lateFee = props.invoice?.late_fee ?? 0; // stays through edits, on the server too
const totals = computed(() => {
    const t = calculateTotals(
        form.items,
        {
            discount: form.discount,
            discountType: form.discount_type,
            shipping: form.shipping,
            taxPercent: invoiceRate.value,
            taxName: form.tax_name,
        },
        props.taxCodes,
    );
    return { ...t, lateFee, total: Math.round((t.total + lateFee) * 100) / 100 };
});
/** One tax sits beside its picker; two-part taxes and taxes per line are listed below it */
const singleTax = computed(() => totals.value.taxes.length < 2 && !showOverrides.value);
const deposit = computed(() =>
    form.deposit_type === 'amount' ? num(form.deposit) : Math.round((totals.value.total - lateFee) * Math.min(100, num(form.deposit))) / 100,
);

// ---- Validation shown while typing ----
const duplicateNumber = computed(() => props.usedNumbers.some((n) => n?.toLowerCase() === form.invoice_number?.trim().toLowerCase()));
const dueBeforeIssue = computed(() => {
    const end = isEstimate.value ? form.valid_until : form.due_date;
    return end && form.date && end < form.date;
});

// ---- Line items ----
const itemsEl = ref<HTMLElement | null>(null);
function focusLine(n: number) {
    nextTick(() => itemsEl.value?.querySelectorAll('textarea')[n]?.focus());
}
function addItem(focus = true) {
    form.items.push(blankItem());
    if (focus) focusLine(form.items.length - 1);
}
function addProduct(product: Product) {
    const line: Item = {
        id: null,
        description: product.description ? `${product.name}\n${product.description}` : product.name,
        quantity: 1,
        rate: product.unit_price,
        tax_code: product.tax_code || invoiceTax.value || defaultTax.value,
        product_id: product.id,
    };
    // A product with its own tax opens per-line tax, so the difference shows
    if (invoiceTax.value && line.tax_code !== invoiceTax.value) showOverrides.value = true;
    const last = form.items[form.items.length - 1];
    if (last && !last.description.trim() && !num(last.rate)) Object.assign(last, { ...line, id: last.id });
    else form.items.push(line);
    nextTick(regrowAll);
}
const productQuery = ref('');
// Room the products list leaves at the screen's edges: phones keep it above the tab bar and the Save bar (#156)
const menuRoom = () => ({ top: 16, right: 16, left: 16, bottom: window.matchMedia('(max-width: 47.999rem)').matches ? 170 : 96 });
const shownProducts = computed(() => {
    const q = productQuery.value.trim().toLowerCase();
    return (q ? props.products.filter((p) => p.name.toLowerCase().includes(q) || p.description?.toLowerCase().includes(q)) : props.products).slice(
        0,
        30,
    );
});
function removeItem(index: number) {
    const [removed] = form.items.splice(index, 1);
    if (!form.items.length) form.items.push(blankItem());
    toast('Line removed.', {
        type: 'info',
        description: removed.description ? `“${removed.description.slice(0, 40)}”` : '',
        action: { label: 'Undo', run: () => form.items.splice(index, 0, removed) },
        duration: 6000,
    });
}
function grow(e: Event | HTMLTextAreaElement) {
    const el = (e instanceof Event ? e.target : e) as HTMLTextAreaElement;
    el.style.height = 'auto';
    el.style.height = el.scrollHeight + 'px';
}
function regrowAll() {
    itemsEl.value?.querySelectorAll('textarea').forEach((el) => grow(el));
}
let ro: ResizeObserver | undefined;
let lastWidth = 0;
onMounted(() => {
    document.fonts?.ready.then(regrowAll);
    // Lines rewrap when the column gets wider or narrower. Regrowing changes the height, so only react to
    // width, a frame later, or the observer would keep re-triggering itself.
    ro = new ResizeObserver(([entry]) => {
        const width = Math.round(entry.contentRect.width);
        if (width === lastWidth) return;
        lastWidth = width;
        requestAnimationFrame(regrowAll);
    });
    if (itemsEl.value) ro.observe(itemsEl.value);
    restoreLocalDraft();
});

// ---- Saving ----
const payload = (status?: string) => ({
    ...form.data(),
    // Still the suggested number: if a teammate just used it, the server picks the next one
    auto_number: !isEdit.value && form.invoice_number === props.nextInvoiceNumber,
    ...(billMode.value === 'client' ? { to_name: '', to_email: '', to_address: '' } : { client_id: null }),
    status: status ?? form.status,
    discount: num(form.discount),
    tax_percent: invoiceRate.value,
    tax_name: invoiceRate.value > 0 ? form.tax_name : '',
    shipping: num(form.shipping),
    deposit: num(form.deposit),
    due_date: isEstimate.value ? null : form.due_date || null,
    valid_until: isEstimate.value ? form.valid_until || null : null,
    items: form.items
        .filter((i, idx) => i.description.trim() || num(i.rate) || form.items.length === 1 || idx === 0)
        .map((i) => ({ ...i, quantity: num(i.quantity), rate: num(i.rate), tax_code: i.tax_code || null })),
});

const saveState = ref<SaveState>(isEdit.value ? 'saved' : 'new');
const savedAt = ref<Date | null>(null);

const canAskDeposit = usePlanFeature('deposits');
// Every plan emails invoices; Free up to 10 a day, which the server checks (#158)
const canEmailInvoice = computed(() => !isEstimate.value);
function finishDraft() {
    if (canEmailInvoice.value) submit('draft', true);
    else submit('sent');
}

/** Optional boxes stay behind small "+" links until they're opened, already filled in, or have something wrong */
const extras = {
    to_address: 'Address',
    ship_to: 'Ship to',
    discount: 'Discount',
    shipping: 'Shipping',
    deposit: 'Deposit',
    notes: 'Notes',
    terms: 'Terms',
} as const;
type Extra = keyof typeof extras;
const isFilled = (k: Extra) => (k === 'discount' || k === 'shipping' || k === 'deposit' ? num(form[k]) !== 0 : !!form[k]);
const filled = () => (Object.keys(extras) as Extra[]).filter(isFilled);
const opened = ref(new Set<Extra>(filled()));
const shows = (k: Extra) => opened.value.has(k) || !!form.errors[k];
const closed = (...keys: Extra[]) => keys.filter((k) => !shows(k));
const extraLabel = (k: Extra) => (k === 'terms' && !isEstimate.value ? 'Payment details' : extras[k]);
async function openExtra(k: Extra) {
    if (k === 'deposit' && !canAskDeposit.value) return openUpgrade('deposits');
    opened.value.add(k);
    await nextTick();
    const box = document.getElementById(k === 'terms' ? 'e-terms_text' : `e-${k}`);
    box?.focus();
    if (box instanceof HTMLInputElement) box.select(); // typing replaces the 0
}

const business = computed(() => props.business);
const businessInitials = computed(() => initials(business.value?.name));

/** What's wrong with a line's numbers or tax, under the line */
const lineErrors = (i: number) =>
    ['quantity', 'rate', 'tax_code'].flatMap((k) => (form.errors as Record<string, string>)[`items.${i}.${k}`] ?? []).join(' ');

function submit(status?: string, composeEmail = false) {
    clearTimeout(autosaveTimer);
    form.transform(() => ({ ...payload(status), compose_email: composeEmail }));
    const opts = {
        preserveScroll: true,
        onSuccess: () => localStorage.removeItem(LOCAL_KEY.value),
        onError: () => {
            toast('Check the highlighted fields.', { type: 'error' });
        },
    };
    if (isEdit.value) form.put(docRoutes.value.update(props.invoice!.id).url, opts);
    else form.post(docRoutes.value.store().url, opts);
}

// Drafts: saved to the server as you type (edit), or kept in this browser until the first save (new).
const LOCAL_KEY = computed(() => `involeaf-new-${noun.value}`);
let autosaveTimer: ReturnType<typeof setTimeout> | undefined;
let lastSaved = JSON.stringify(form.data());
watch(
    () => JSON.stringify(form.data()),
    (now) => {
        clearTimeout(autosaveTimer);
        if (now === lastSaved) return;
        saveState.value = 'dirty';
        autosaveTimer = setTimeout(autosave, 1200);
    },
);

async function autosave() {
    if (!isEdit.value) {
        localStorage.setItem(LOCAL_KEY.value, JSON.stringify({ at: Date.now(), data: form.data() }));
        saveState.value = 'local';
        return;
    }
    if (!isDraft.value || !hasBillTo.value || duplicateNumber.value) return;

    saveState.value = 'saving';
    try {
        const { data } = await axios.put<{ items: { id: number }[]; saved_at: string }>(
            docRoutes.value.autosave(props.invoice!.id).url,
            payload('draft'),
        );
        // Lines added since the last save get their new ids (in order), so the next save updates them instead of adding copies
        const fresh = data.items
            .map((i) => i.id)
            .filter((id) => !form.items.some((x) => x.id === id))
            .sort((x, y) => x - y);
        form.items.forEach((item) => {
            if (!item.id && (item.description.trim() || num(item.rate)) && fresh.length) item.id = fresh.shift() ?? null;
        });
        lastSaved = JSON.stringify(form.data());
        form.clearErrors();
        savedAt.value = new Date(data.saved_at);
        saveState.value = 'saved';
    } catch (e) {
        saveState.value = 'error';
        if (axios.isAxiosError(e) && e.response?.status === 422)
            form.setError(Object.fromEntries(Object.entries<string[]>(e.response.data.errors).map(([k, v]) => [k, v[0]])));
    }
}

type LocalDraft = { at: number; data: FormData };
const restorable = ref<LocalDraft | null>(null);
function restoreLocalDraft() {
    if (isEdit.value) return;
    try {
        const saved: LocalDraft | null = JSON.parse(localStorage.getItem(LOCAL_KEY.value) || 'null');
        if (saved && Date.now() - saved.at < 7 * 86400000 && saved.data?.items?.some((i: Item) => i.description)) restorable.value = saved;
    } catch {
        /* ignore */
    }
}
function restore() {
    if (!restorable.value) return;
    Object.assign(form, {
        ...restorable.value.data,
        invoice_number: form.invoice_number,
        client_id: form.client_id ?? restorable.value.data.client_id,
    });
    termsChoice.value = TERMS.find((t) => t.label === form.payment_terms)?.value ?? 'custom';
    filled().forEach((k) => opened.value.add(k));
    syncTax();
    restorable.value = null;
    nextTick(regrowAll);
}
function discardLocal() {
    localStorage.removeItem(LOCAL_KEY.value);
    restorable.value = null;
}

const saveLabel = computed(
    () =>
        ({
            new: 'New draft · not saved yet',
            dirty: isEdit.value ? (isDraft.value ? 'Unsaved changes' : 'Unsaved changes · save to update') : 'New draft · not saved yet',
            saving: 'Saving…',
            saved: savedAt.value
                ? `Draft saved ${savedAt.value.toLocaleTimeString('en-CA', { hour: 'numeric', minute: '2-digit' })}`
                : isDraft.value
                  ? 'Draft · saved automatically'
                  : 'All changes saved',
            error: 'Couldn’t autosave · check the fields',
            local: 'Kept in this browser · save to keep it',
        })[saveState.value],
);

// Leaving with unsaved changes
function beforeUnload(e: BeforeUnloadEvent) {
    if (['dirty', 'error'].includes(saveState.value) && !(isEdit.value && isDraft.value)) {
        e.preventDefault();
        e.returnValue = '';
    }
}
// Command or Control S saves; a draft stays a draft
function saveKey(e: KeyboardEvent) {
    if (!isShortcut(e, 's')) return;
    e.preventDefault();
    if (e.repeat || form.processing) return;
    submit(isDraft.value ? 'draft' : undefined);
}
onMounted(() => {
    window.addEventListener('beforeunload', beforeUnload);
    window.addEventListener('keydown', saveKey);
});
onUnmounted(() => {
    window.removeEventListener('keydown', saveKey);
    window.removeEventListener('beforeunload', beforeUnload);
    clearTimeout(autosaveTimer);
    ro?.disconnect();
});

const preview = ref(false);
const qtyLabel = computed(() => quantityLabels[form.quantity_label] ?? 'Qty');
const paperInvoice = computed(() => ({ ...form.data(), terms_label: form.payment_terms }));
const clientAddress = computed(() => {
    const c = client.value;
    if (!c) return '';
    return [c.billing_address_line1, [c.billing_city, c.billing_state].filter(Boolean).join(', ')].filter(Boolean).join(' · ');
});
const title = computed(() => (isEdit.value ? `Edit ${props.invoice?.invoice_number}` : `New ${noun.value}`));
const indexLabel = computed(() => (isEstimate.value ? 'Estimates' : 'Invoices'));
</script>

<template>
    <AuthenticatedLayout :title="title" :crumbs="[{ label: indexLabel, href: docRoutes.index().url }]">
        <template #subtitle>
            <span class="inline-flex items-center gap-1.5">
                <LoaderCircle v-if="saveState === 'saving'" class="ic animate-spin" />
                <Check v-else-if="saveState === 'saved'" class="ic text-paid-fg" />
                <CircleAlert v-else-if="saveState === 'error'" class="ic text-destructive" />
                {{ saveLabel }}
            </span>
        </template>
        <!-- No Preview button up here on phones: the bar's Total opens it (one way, and the form starts higher) -->
        <div
            v-if="restorable"
            class="rise mb-5 flex flex-wrap items-center gap-3 rounded-lg bg-primary-soft px-4 py-3 text-sm text-primary-soft-foreground"
        >
            <span class="flex-1"
                >You have an unsaved {{ noun }} from
                {{ new Date(restorable.at).toLocaleString('en-CA', { dateStyle: 'medium', timeStyle: 'short' }) }}</span
            >
            <button type="button" class="btn-secondary btn-sm" @click="discardLocal">Discard</button>
            <button type="button" class="btn-primary btn-sm" @click="restore">Restore it</button>
        </div>

        <div class="paper-box">
            <form class="paper rise max-w-none!" style="--i: 1" :aria-label="title" novalidate @submit.prevent="submit()">
                <div class="grid12 top">
                    <div class="brand">
                        <img v-if="business?.logo_url" :src="business.logo_url" :alt="business.name" class="max-h-14 max-w-40 object-contain" />
                        <div v-else class="logo mark" aria-hidden="true">{{ businessInitials }}</div>
                    </div>
                    <div class="title side" aria-hidden="true">{{ Noun }}</div>
                    <div class="side">
                        <label for="e-num" class="tag">{{ Noun }} number</label>
                        <input
                            id="e-num"
                            v-model="form.invoice_number"
                            class="field text-right"
                            :class="(duplicateNumber || form.errors.invoice_number) && 'field-err'"
                        />
                        <p v-if="duplicateNumber" class="err" role="alert">An invoice or estimate already has this number.</p>
                        <p v-else-if="form.errors.invoice_number" class="err" role="alert">{{ form.errors.invoice_number }}</p>
                    </div>
                    <div class="party from">
                        <span class="tag">From</span>
                        <div class="said">
                            <strong>{{ business?.name }}</strong>
                            <div>{{ business?.address.join(', ') }}</div>
                            <div v-if="business?.tax_number">{{ business.tax_label || 'GST/HST' }} {{ business.tax_number }}</div>
                        </div>
                        <div v-if="can.manageTeam" class="adds">
                            <Link :href="businessRoutes.edit().url" class="add plain">Edit business details</Link>
                        </div>
                    </div>
                </div>

                <div class="facts grid12">
                    <div class="party">
                        <template v-if="billMode === 'typed'">
                            <label for="e-to-name" class="tag">{{ isEstimate ? 'For' : 'Bill to' }}</label>
                            <input
                                id="e-to-name"
                                v-model="form.to_name"
                                class="field"
                                :class="(form.errors.to_name || form.errors.client_id) && 'field-err'"
                                placeholder="Client name"
                                autocomplete="off"
                            />
                            <p v-if="form.errors.to_name || form.errors.client_id" class="err" role="alert">
                                {{ form.errors.to_name || form.errors.client_id }}
                            </p>
                            <input
                                id="e-to-email"
                                v-model="form.to_email"
                                type="email"
                                class="field spaced"
                                :class="form.errors.to_email && 'field-err'"
                                placeholder="Email (optional)"
                                aria-label="Client email, optional"
                                autocomplete="off"
                            />
                            <p v-if="form.errors.to_email" class="err" role="alert">{{ form.errors.to_email }}</p>
                            <textarea
                                v-if="shows('to_address')"
                                id="e-to_address"
                                v-model="form.to_address"
                                rows="2"
                                class="field spaced"
                                placeholder="Client address"
                                aria-label="Client address"
                            ></textarea>
                            <p v-if="form.errors.to_address" class="err" role="alert">{{ form.errors.to_address }}</p>
                        </template>
                        <template v-else>
                            <span class="tag">{{ isEstimate ? 'For' : 'Bill to' }}</span>
                            <ClientPicker v-model="form.client_id" :clients="clients" :invalid="!!form.errors.client_id" />
                            <p v-if="form.errors.client_id" class="err" role="alert">{{ form.errors.client_id }}</p>
                            <div v-if="client" class="said mt-2">
                                <div v-if="clientAddress">{{ clientAddress }}</div>
                                <div class="break-words">{{ client.email || 'No email saved' }}</div>
                            </div>
                        </template>
                        <template v-if="shows('ship_to')">
                            <label for="e-ship_to" class="tag">Ship to</label>
                            <textarea
                                id="e-ship_to"
                                v-model="form.ship_to"
                                rows="1"
                                maxlength="255"
                                class="field"
                                :class="form.errors.ship_to && 'field-err'"
                                placeholder="Delivery address"
                            ></textarea>
                            <p v-if="form.errors.ship_to" class="err" role="alert">{{ form.errors.ship_to }}</p>
                        </template>
                        <div class="adds">
                            <button
                                v-for="k in billMode === 'typed' ? closed('to_address', 'ship_to') : closed('ship_to')"
                                :key="k"
                                type="button"
                                class="add"
                                :aria-label="`Add ${extraLabel(k).toLowerCase()}`"
                                :data-test="`open-${k}`"
                                @click="openExtra(k)"
                            >
                                {{ extraLabel(k) }}
                            </button>
                            <Link v-if="client" :href="clientsRoutes.edit(client.id).url" class="add plain">Edit client</Link>
                            <button v-if="billMode === 'client'" type="button" class="add plain" data-test="bill-typed" @click="billTo('typed')">
                                Bill someone else
                            </button>
                            <button v-else-if="clients.length" type="button" class="add plain" data-test="bill-client" @click="billTo('client')">
                                Choose a saved client
                            </button>
                            <Link v-else :href="clientsRoutes.create({ query: { return: 'invoice' } }).url" class="add plain">Save a client</Link>
                        </div>
                    </div>
                    <div class="fact">
                        <label for="e-date" class="tag">Issued</label>
                        <input id="e-date" v-model="form.date" type="date" class="field" :class="form.errors.date && 'field-err'" />
                        <p v-if="form.errors.date" class="err" role="alert">{{ form.errors.date }}</p>
                    </div>
                    <div v-if="!isEstimate" class="fact">
                        <label for="e-terms" class="tag">Terms</label>
                        <select id="e-terms" v-model="termsChoice" class="field">
                            <option v-for="t in TERMS" :key="t.value" :value="t.value">{{ t.label }}</option>
                        </select>
                    </div>
                    <div v-if="isEstimate" class="fact">
                        <label for="e-valid" class="tag">Valid until</label>
                        <input
                            id="e-valid"
                            v-model="form.valid_until"
                            type="date"
                            class="field"
                            :class="{ 'field-err': dueBeforeIssue || form.errors.valid_until, blank: !form.valid_until }"
                        />
                        <p v-if="dueBeforeIssue" class="err" role="alert">Can’t be before the issue date.</p>
                        <p v-else-if="form.errors.valid_until" class="err" role="alert">{{ form.errors.valid_until }}</p>
                    </div>
                    <div v-else class="fact">
                        <label for="e-due" class="tag">Due</label>
                        <input
                            id="e-due"
                            v-model="form.due_date"
                            type="date"
                            class="field"
                            :class="{ 'field-err': dueBeforeIssue || form.errors.due_date, blank: !form.due_date }"
                            @input="termsChoice = 'custom'"
                        />
                        <p v-if="dueBeforeIssue" class="err" role="alert">Due date can’t be before the issue date.</p>
                        <p v-else-if="form.errors.due_date" class="err" role="alert">{{ form.errors.due_date }}</p>
                    </div>
                    <div class="fact">
                        <label for="e-po" class="tag">PO number <span class="font-normal opacity-80">(optional)</span></label>
                        <input id="e-po" v-model="form.po_number" class="field" :class="form.errors.po_number && 'field-err'" />
                        <p v-if="form.errors.po_number" class="err" role="alert">{{ form.errors.po_number }}</p>
                    </div>
                    <div class="due">
                        <div class="flex items-center justify-between gap-2 text-sm font-semibold">
                            <span>{{ amountLabel }}</span><span>{{ currency }}</span>
                        </div>
                        <div
                            class="num pt-2 leading-none font-bold tracking-tight break-all"
                            :class="formatMoney(totals.total, currency).length > 13 ? 'text-base' : 'text-2xl'"
                        >
                            {{ formatMoney(totals.total, currency) }}
                        </div>
                    </div>
                </div>

                <div v-if="legacyTax > 0" class="mt-4 flex items-start gap-2 text-sm text-muted-foreground">
                    <Info class="ic mt-0.5 shrink-0" />This {{ noun }} uses one {{ legacyTax }}% tax for everything. Choose a tax under the subtotal
                    to use the current rates.
                </div>
                <!-- Computers: column headings. Phones name the boxes on each line instead (#155) -->
                <div class="grid12 line head wide-only" :class="{ taxed: showOverrides }">
                    <span class="what">Description</span>
                    <span class="pick">
                        {{ qtyLabel }}
                        <select v-model="form.quantity_label" aria-label="Charge by" data-test="quantity-label">
                            <option v-for="(label, value) in quantityLabels" :key="value" :value="value">{{ label }}</option>
                        </select>
                    </span>
                    <span class="wide-only">Rate</span>
                    <span v-if="showOverrides" class="wide-only text-left!">Tax</span>
                    <span class="wide-only">Amount</span>
                </div>
                <div ref="itemsEl">
                    <div v-for="(item, i) in form.items" :key="i" class="grid12 line" :class="{ taxed: showOverrides }">
                        <div class="what">
                            <label :for="`e-desc-${i}`" class="tag line-tag">Description</label>
                            <textarea
                                :id="`e-desc-${i}`"
                                v-model="item.description"
                                rows="1"
                                class="field overflow-hidden"
                                :class="form.errors[`items.${i}.description`] && 'field-err'"
                                placeholder="What did you do?"
                                :aria-label="`Line ${i + 1} description`"
                                @input="grow"
                            ></textarea>
                            <button type="button" class="remove" :aria-label="`Remove line ${i + 1}`" @click="removeItem(i)">
                                <Trash2 class="ic" />
                            </button>
                            <p v-if="form.errors[`items.${i}.description`]" class="err" role="alert">{{ form.errors[`items.${i}.description`] }}</p>
                        </div>
                        <div class="qty">
                            <span class="tag pick line-tag">
                                {{ qtyLabel }}
                                <select v-model="form.quantity_label" :aria-label="`Charge by, line ${i + 1}`">
                                    <option v-for="(label, value) in quantityLabels" :key="value" :value="value">{{ label }}</option>
                                </select>
                            </span>
                            <StepInput
                                v-model="item.quantity"
                                :class="form.errors[`items.${i}.quantity`] && 'field-err'"
                                :label="`${qtyLabel.toLowerCase()}, line ${i + 1}`"
                                :min="0"
                                :max="100000"
                                :aria-label="`Line ${i + 1} quantity`"
                            />
                        </div>
                        <div class="rate">
                            <label :for="`e-rate-${i}`" class="tag line-tag">Rate</label>
                            <StepInput
                                v-model="item.rate"
                                :id="`e-rate-${i}`"
                                :class="form.errors[`items.${i}.rate`] && 'field-err'"
                                :label="`rate, line ${i + 1}`"
                                placeholder="0.00"
                                :aria-label="`Line ${i + 1} rate`"
                                @keydown.enter.prevent="i === form.items.length - 1 ? addItem() : null"
                            />
                        </div>
                        <select
                            v-if="showOverrides"
                            v-model="item.tax_code"
                            class="field by-line"
                            :class="form.errors[`items.${i}.tax_code`] && 'field-err'"
                            :aria-label="`Line ${i + 1} tax`"
                        >
                            <option :value="null" disabled>Choose tax</option>
                            <option v-for="t in taxOptions" :key="t.value" :value="t.value">{{ t.label }}</option>
                        </select>
                        <div class="num sum">
                            <span class="line-tag">Amount</span>{{ formatMoney(num(item.quantity) * num(item.rate), currency) }}
                        </div>
                        <p v-if="lineErrors(i)" class="err full" role="alert">{{ lineErrors(i) }}</p>
                    </div>
                </div>
                <p v-if="form.errors.items" class="err" role="alert">{{ form.errors.items }}</p>
                <div class="adds mt-2">
                    <button type="button" class="add" @click="addItem()">Add line</button>
                    <DropdownMenuRoot v-if="products.length" @update:open="(o) => o && (productQuery = '')">
                        <DropdownMenuTrigger class="add plain">From products & services</DropdownMenuTrigger>
                        <DropdownMenuPortal>
                            <!-- Kept 16px inside the screen, and clear of the bars at the bottom: the tab bar and Save bar on phones (#156) -->
                            <DropdownMenuContent
                                align="start"
                                :side-offset="6"
                                :collision-padding="menuRoom()"
                                class="menu pop max-h-[min(20rem,var(--reka-dropdown-menu-content-available-height))] w-[min(20rem,calc(100vw-2rem))] overflow-y-auto"
                            >
                                <div v-if="products.length > 8" class="p-1.5">
                                    <input
                                        v-model="productQuery"
                                        class="field h-9"
                                        placeholder="Search products and services"
                                        aria-label="Search products and services"
                                        @keydown.stop
                                    />
                                </div>
                                <DropdownMenuItem v-for="p in shownProducts" :key="p.id" class="menu-i items-start" @select="addProduct(p)">
                                    <span class="min-w-0 flex-1"
                                        ><span class="block truncate font-medium">{{ p.name }}</span
                                        ><span v-if="p.description" class="block truncate text-xs text-muted-foreground">{{
                                            p.description
                                        }}</span></span
                                    >
                                    <span class="num shrink-0 text-xs text-muted-foreground"
                                        >{{ formatMoney(p.unit_price, currency) }}<template v-if="p.unit"> / {{ p.unit }}</template></span
                                    >
                                </DropdownMenuItem>
                                <p v-if="!shownProducts.length" class="px-3 py-2 text-sm text-muted-foreground">Nothing matches.</p>
                            </DropdownMenuContent>
                        </DropdownMenuPortal>
                    </DropdownMenuRoot>
                    <Link v-else :href="productsRoutes.index().url" class="add plain">Save things you sell often</Link>
                    <!-- Last: the one used least -->
                    <button type="button" class="add plain" :aria-expanded="showOverrides" data-test="tax-per-line" @click="toggleOverrides">
                        {{ showOverrides ? 'Hide tax per line' : 'Tax per line' }}
                    </button>
                </div>

                <div class="totals">
                    <div class="row">
                        <span>Subtotal</span><span class="num val">{{ formatMoney(totals.subtotal, currency) }}</span>
                    </div>
                    <template v-if="shows('discount')">
                        <div class="row">
                            <label for="e-discount">Discount</label>
                            <span class="pair">
                                <input
                                    id="e-discount"
                                    v-model="form.discount"
                                    inputmode="decimal"
                                    class="field num"
                                    :class="form.errors.discount && 'field-err'"
                                />
                                <select v-model="form.discount_type" class="field" aria-label="Discount type">
                                    <option value="percent">%</option>
                                    <option value="amount">{{ currencySymbol(currency) }}</option>
                                </select>
                            </span>
                            <span class="num val">{{ totals.discount ? '−' : '' }}{{ formatMoney(totals.discount, currency) }}</span>
                        </div>
                        <p v-if="form.errors.discount" class="err mt-0! text-right" role="alert">{{ form.errors.discount }}</p>
                    </template>
                    <div class="row">
                        <label for="e-tax">Tax</label>
                        <select
                            id="e-tax"
                            :value="invoiceTax"
                            class="field min-w-0"
                            data-test="invoice-tax"
                            @change="setInvoiceTax(($event.target as HTMLSelectElement).value)"
                        >
                            <option v-if="!invoiceTax" :value="null" disabled>
                                {{ legacyTax > 0 ? `${legacyTax}% (older rate)` : 'Choose tax' }}
                            </option>
                            <option v-for="t in taxOptions" :key="t.value" :value="t.value">{{ t.label }}</option>
                        </select>
                        <span v-if="singleTax" class="num val">{{ formatMoney(totals.taxes[0]?.amount ?? 0, currency) }}</span>
                    </div>
                    <template v-if="usesCustomTax">
                        <div class="row">
                            <span></span>
                            <input
                                v-model="form.tax_name"
                                class="field min-w-0 flex-1"
                                maxlength="40"
                                placeholder="Tax name"
                                aria-label="Custom tax name"
                            />
                            <span class="percent"
                                ><input
                                    v-model="form.tax_percent"
                                    inputmode="decimal"
                                    class="field num"
                                    :class="form.errors.tax_percent && 'field-err'"
                                    placeholder="0"
                                    aria-label="Custom tax rate"
                            /></span>
                        </div>
                        <p v-if="form.errors.tax_percent" class="err mt-0! text-right" role="alert">{{ form.errors.tax_percent }}</p>
                    </template>
                    <template v-if="!singleTax">
                        <div v-for="t in totals.taxes" :key="t.label" class="row">
                            <span>{{ t.label }}</span><span class="num val">{{ formatMoney(t.amount, currency) }}</span>
                        </div>
                    </template>
                    <template v-if="shows('shipping')">
                        <div class="row">
                            <label for="e-shipping">Shipping</label>
                            <input
                                id="e-shipping"
                                v-model="form.shipping"
                                inputmode="decimal"
                                class="field num end"
                                :class="form.errors.shipping && 'field-err'"
                            />
                        </div>
                        <p v-if="form.errors.shipping" class="err mt-0! text-right" role="alert">{{ form.errors.shipping }}</p>
                    </template>
                    <div v-if="lateFee" class="row">
                        <span>Late fee</span><span class="num val">{{ formatMoney(lateFee, currency) }}</span>
                    </div>
                    <div class="row strong">
                        <span>Total</span><span class="num val">{{ formatMoney(totals.total, currency) }}</span>
                    </div>
                    <template v-if="!isEstimate && shows('deposit')">
                        <div class="row">
                            <label for="e-deposit">Deposit</label>
                            <span class="pair">
                                <input
                                    id="e-deposit"
                                    v-model="form.deposit"
                                    inputmode="decimal"
                                    class="field num"
                                    :class="form.errors.deposit && 'field-err'"
                                />
                                <select v-model="form.deposit_type" class="field" aria-label="Deposit type">
                                    <option value="percent">%</option>
                                    <option value="amount">{{ currencySymbol(currency) }}</option>
                                </select>
                            </span>
                            <span class="num val">{{ formatMoney(deposit, currency) }}</span>
                        </div>
                        <p v-if="form.errors.deposit" class="err mt-0! text-right" role="alert">{{ form.errors.deposit }}</p>
                        <p v-else-if="deposit > 0 && deposit < totals.total" class="text-right text-sm text-muted-foreground">
                            Due first. The other {{ formatMoney(totals.total - deposit, currency) }} is due
                            {{ form.due_date ? formatDate(form.due_date) : 'later' }}.
                        </p>
                        <p v-else-if="deposit > totals.total && totals.total > 0" class="text-right text-sm text-muted-foreground">
                            That’s more than the total, so the full amount is due.
                        </p>
                    </template>
                    <div class="adds">
                        <button
                            v-for="k in isEstimate ? closed('discount', 'shipping') : closed('discount', 'shipping', 'deposit')"
                            :key="k"
                            type="button"
                            class="add"
                            :aria-label="`Add ${extraLabel(k).toLowerCase()}`"
                            :data-test="`open-${k}`"
                            @click="openExtra(k)"
                        >
                            {{ extraLabel(k) }}
                        </button>
                    </div>
                </div>

                <div class="footer">
                    <div v-if="shows('notes')">
                        <label for="e-notes" class="tag">Notes</label>
                        <textarea id="e-notes" v-model="form.notes" rows="2" class="field" placeholder="Thank you for your business"></textarea>
                        <p v-if="form.errors.notes" class="err" role="alert">{{ form.errors.notes }}</p>
                    </div>
                    <div v-if="shows('terms')">
                        <label for="e-terms_text" class="tag">{{ extraLabel('terms') }}</label>
                        <textarea
                            id="e-terms_text"
                            v-model="form.terms"
                            rows="2"
                            class="field"
                            :placeholder="isEstimate ? 'e.g. 50% before work starts' : 'How your client should pay you'"
                        ></textarea>
                        <p v-if="form.errors.terms" class="err" role="alert">{{ form.errors.terms }}</p>
                    </div>
                    <div class="adds sm:col-span-2">
                        <button
                            v-for="k in closed('notes', 'terms')"
                            :key="k"
                            type="button"
                            class="add"
                            :aria-label="`Add ${extraLabel(k).toLowerCase()}`"
                            :data-test="`open-${k}`"
                            @click="openExtra(k)"
                        >
                            {{ extraLabel(k) }}
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Computers: always in reach, like the free invoice page -->
        <div class="floatbar sticky bottom-4 z-bar mx-auto mt-6 w-max max-w-full gap-2 max-md:hidden">
            <div class="min-w-32 pr-4 pl-2">
                <span class="block text-xs text-muted-foreground">{{ amountLabel }}</span>
                <strong class="num block truncate text-lg leading-tight font-semibold">{{ formatMoney(totals.total, currency) }}</strong>
            </div>
            <button type="button" class="btn-secondary" data-test="open-preview" @click="preview = true"><Eye class="ic" />Preview</button>
            <button v-if="isDraft" type="button" class="btn-secondary" :disabled="form.processing" @click="submit('draft')">Save draft</button>
            <button v-if="isDraft" type="button" class="btn-primary" :disabled="form.processing" @click="finishDraft">
                <Send class="ic" />{{ canEmailInvoice ? 'Save & review email' : 'Save & mark sent (no email)' }}
            </button>
            <button v-else type="button" class="btn-primary" :disabled="form.processing" @click="submit()"><Check class="ic" />Save changes</button>
        </div>

        <!-- Phone: total + save, always 12px above the tab bar (which hides its New button here), 44px buttons (#104).
             Sticky, so the page always leaves room for it (.phone-bar in app.css, #157). The total is never cut short:
             on a small phone or with a big amount the buttons move to a second row. -->
        <div class="phone-bar floatbar sticky bottom-[calc(var(--tabbar-h)+12px)] z-bar -mx-1 mt-4 flex-wrap gap-2 px-3 md:hidden">
            <button type="button" class="min-h-11 flex-1 pl-1 text-left whitespace-nowrap" data-test="phone-total" @click="preview = true">
                <span class="flex items-center gap-1 text-xs text-muted-foreground">Total<Eye class="ic-sm" aria-hidden="true" /></span>
                <span class="num block text-lg leading-tight font-semibold">{{ formatMoney(totals.total, currency) }}</span>
                <span class="sr-only">Open the preview</span>
            </button>
            <div class="flex grow gap-2 *:grow">
                <button v-if="isDraft" type="button" class="btn-secondary btn-sm h-11" :disabled="form.processing" @click="submit('draft')">
                    Save draft
                </button>
                <button
                    type="button"
                    class="btn-primary btn-sm h-11"
                    :aria-label="isDraft && !canEmailInvoice ? 'Mark sent (no email)' : undefined"
                    :disabled="form.processing"
                    @click="isDraft ? finishDraft() : submit()"
                >
                    {{ isDraft ? (canEmailInvoice ? 'Review email' : 'Mark sent') : 'Save changes' }}
                </button>
            </div>
        </div>

        <Modal v-model:open="preview" title="Preview" description="What your client sees" size="max-w-2xl">
            <InvoicePaper
                :invoice="paperInvoice"
                :client="client"
                :totals="totals"
                :currency="currency"
                :business="business"
                :kind="kind"
                :tax-codes="taxCodes"
            />
        </Modal>
    </AuthenticatedLayout>
</template>

<style scoped src="./paper.css"></style>
