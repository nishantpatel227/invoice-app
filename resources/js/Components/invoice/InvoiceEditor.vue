<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { DropdownMenuRoot, DropdownMenuTrigger, DropdownMenuPortal, DropdownMenuContent, DropdownMenuItem } from 'reka-ui';
import { BookOpen, ChevronDown, CircleAlert, Eye, Info, Pencil, Plus, Send, X, Check, LoaderCircle } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ClientPicker from './ClientPicker.vue';
import InvoicePaper from './InvoicePaper.vue';
import Modal from '@/Components/ui/Modal.vue';
import SelectField from '@/Components/ui/SelectField.vue';
import { isShortcut } from '@/lib/keys';
import { currencySymbol, formatMoney } from '@/lib/money';
import { addDays, formatDate, toISODate, today } from '@/lib/dates';
import { calculateTotals, num } from '@/lib/totals';
import { quantityLabels } from '@/lib/status';
import { toast } from '@/lib/toast';
import invoiceRoutes from '@/routes/invoices';
import estimateRoutes from '@/routes/estimates';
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
    from_name: string;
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
    quantity_label: string;
    notes: string;
    terms: string;
    status: string;
    items: Item[];
};

const isEstimate = computed(() => props.kind === 'estimate');
const noun = computed(() => (isEstimate.value ? 'estimate' : 'invoice'));
const Noun = computed(() => (isEstimate.value ? 'Estimate' : 'Invoice'));
const docRoutes = computed(() => (isEstimate.value ? estimateRoutes : invoiceRoutes));
const isEdit = computed(() => !!props.invoice);
const isDraft = computed(() => !props.invoice || props.invoice.status === 'draft');

// ---- Payment terms ----
const termsDays = Number(props.defaults.terms_days ?? 14);
const TERMS = [
    { value: '0', label: 'Due on receipt' },
    ...[7, 14, 30, 45, 60]
        .concat([7, 14, 30, 45, 60].includes(termsDays) || termsDays === 0 ? [] : [termsDays])
        .sort((a, b) => a - b)
        .map((d) => ({ value: String(d), label: `Net ${d}` })),
    { value: 'custom', label: 'Custom date' },
];

// ---- Tax: each line has its own; new lines get the client's province rate, else the business default ----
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
    tax_code: tax ?? defaultTax.value,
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
            from_name: props.defaults.from_name ?? props.user?.name ?? '',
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
        from_name: inv.from_name ?? '',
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
const hasBillTo = computed(() => (billMode.value === 'client' ? !!form.client_id : !!form.to_name.trim()));
// A new document's first line takes the default once the client (and so the province) is known
if (!props.invoice) form.items[0].tax_code = defaultTax.value;

// Changing the client on a new document moves lines that still have the old default to the new one
watch(defaultTax, (now, before) => {
    if (isEdit.value) return;
    form.items.forEach((i) => {
        if (!i.tax_code || i.tax_code === before) i.tax_code = now;
    });
});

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
const totals = computed(() =>
    calculateTotals(
        form.items,
        {
            discount: form.discount,
            discountType: form.discount_type,
            shipping: form.shipping,
            taxPercent: invoiceRate.value,
            taxName: form.tax_name,
        },
        props.taxCodes,
    ),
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
        tax_code: product.tax_code || defaultTax.value,
        product_id: product.id,
    };
    const last = form.items[form.items.length - 1];
    if (last && !last.description.trim() && !num(last.rate)) Object.assign(last, { ...line, id: last.id });
    else form.items.push(line);
    nextTick(regrowAll);
}
const productQuery = ref('');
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
    toast('Line removed', {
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
    due_date: isEstimate.value ? null : form.due_date || null,
    valid_until: isEstimate.value ? form.valid_until || null : null,
    items: form.items
        .filter((i, idx) => i.description.trim() || num(i.rate) || form.items.length === 1 || idx === 0)
        .map((i) => ({ ...i, quantity: num(i.quantity), rate: num(i.rate), tax_code: i.tax_code || null })),
});

const saveState = ref<SaveState>(isEdit.value ? 'saved' : 'new');
const savedAt = ref<Date | null>(null);

const page = usePage();
const canEmailInvoice = computed(() => !isEstimate.value && page.props.auth.plan?.features.emailing);
function finishDraft() {
    if (canEmailInvoice.value) submit('draft', true);
    else submit('sent');
}

/** On phones these stay behind small "+" buttons until they're tapped, or have something wrong or an amount to show */
const extras = { notes: 'Notes', terms: 'Terms', discount: 'Discount', shipping: 'Shipping' };
type Extra = keyof typeof extras;
const opened = ref(new Set<Extra>());
const shows = (k: Extra) => opened.value.has(k) || !!form.errors[k] || ((k === 'discount' || k === 'shipping') && num(form[k]) !== 0);
const closedExtras = computed(() =>
    (Object.keys(extras) as Extra[])
        .filter((k) => !shows(k))
        .map((k) => ({ key: k, label: extras[k], text: k in { notes: 1, terms: 1 } ? form[k] : '' })),
);
const extraIds: Record<Extra, string> = { notes: 'e-notes', terms: 'e-tt', discount: 'e-disc', shipping: 'e-ship' };
async function openExtra(k: Extra) {
    opened.value.add(k);
    await nextTick();
    const box = document.getElementById(extraIds[k]);
    box?.focus();
    if (box instanceof HTMLInputElement) box.select(); // typing replaces the 0
}

/** On phones the details fold into one line until they're tapped or something in them is wrong */
const detailsOpen = ref(false);
const detailsFolded = computed(
    () =>
        !detailsOpen.value &&
        !duplicateNumber.value &&
        !dueBeforeIssue.value &&
        !(['invoice_number', 'date', 'due_date', 'valid_until', 'payment_terms', 'po_number', 'from_name'] as const).some((k) => form.errors[k]),
);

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
            toast('Check the highlighted fields', { type: 'error' });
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
    <AuthenticatedLayout :title="title" :crumbs="[{ label: indexLabel, href: docRoutes.index().url }]" wide>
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
            <button v-if="isDraft" type="button" class="btn-secondary hidden md:inline-flex" :disabled="form.processing" @click="submit('draft')">
                Save draft
            </button>
            <button v-if="isDraft" type="button" class="btn-primary hidden md:inline-flex" :disabled="form.processing" @click="finishDraft">
                <Send class="ic" />{{ canEmailInvoice ? 'Save & review email' : 'Save & mark sent (no email)' }}
            </button>
            <button v-else type="button" class="btn-primary hidden md:inline-flex" :disabled="form.processing" @click="submit()">
                <Check class="ic" />Save changes
            </button>
        </template>

        <div
            v-if="restorable"
            class="rise mb-5 flex flex-wrap items-center gap-3 rounded-2xl bg-primary-soft px-4 py-3 text-sm text-primary-soft-foreground"
        >
            <span class="flex-1"
                >You have an unsaved {{ noun }} from
                {{ new Date(restorable.at).toLocaleString('en-CA', { dateStyle: 'medium', timeStyle: 'short' }) }}.</span
            >
            <button type="button" class="btn-secondary btn-sm" @click="discardLocal">Discard</button>
            <button type="button" class="btn-primary btn-sm" @click="restore">Restore it</button>
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,440px)]">
            <form class="grid grid-cols-[minmax(0,1fr)] content-start gap-5" novalidate @submit.prevent="submit()">
                <!-- Bill to -->
                <section class="panel rise" style="--i: 1" aria-labelledby="h-bill">
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <h2 id="h-bill" class="text-lg font-semibold">Bill to</h2>
                        <Link
                            v-if="client && billMode === 'client'"
                            :href="clientsRoutes.edit(client.id).url"
                            class="text-sm font-medium text-primary hover:underline"
                            >Edit client</Link
                        >
                    </div>
                    <div class="seg mb-4 w-max" role="radiogroup" aria-label="Who you're billing">
                        <button
                            type="button"
                            role="radio"
                            :aria-checked="billMode === 'client'"
                            :class="billMode === 'client' && 'on'"
                            @click="billMode = 'client'"
                        >
                            Saved client
                        </button>
                        <button
                            type="button"
                            role="radio"
                            :aria-checked="billMode === 'typed'"
                            :class="billMode === 'typed' && 'on'"
                            @click="billMode = 'typed'"
                        >
                            Someone else
                        </button>
                    </div>
                    <div v-if="billMode === 'typed'" class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="e-to-name" class="lbl">Name</label>
                            <input
                                id="e-to-name"
                                v-model="form.to_name"
                                class="field"
                                :class="(form.errors.to_name || form.errors.client_id) && 'field-err'"
                                placeholder="Person or business"
                                autocomplete="off"
                            />
                            <p v-if="form.errors.to_name || form.errors.client_id" class="err" role="alert">
                                {{ form.errors.to_name || form.errors.client_id }}
                            </p>
                        </div>
                        <div>
                            <label for="e-to-email" class="lbl">Email <span class="font-normal text-muted-foreground">(optional)</span></label>
                            <input
                                id="e-to-email"
                                v-model="form.to_email"
                                type="email"
                                class="field"
                                :class="form.errors.to_email && 'field-err'"
                                autocomplete="off"
                            />
                            <p v-if="form.errors.to_email" class="err" role="alert">{{ form.errors.to_email }}</p>
                        </div>
                        <div class="fld sm:col-span-2">
                            <label for="e-to-address" class="lbl">Address <span class="font-normal text-muted-foreground">(optional)</span></label>
                            <textarea id="e-to-address" v-model="form.to_address" rows="3" class="field"></textarea>
                            <p v-if="form.errors.to_address" class="err" role="alert">{{ form.errors.to_address }}</p>
                        </div>
                    </div>
                    <div v-else-if="!clients.length" class="soft-brand rounded-lg p-4 text-sm">
                        You have no clients yet.
                        <Link :href="clientsRoutes.create({ query: { return: 'invoice' } }).url" class="font-medium text-primary underline"
                            >Add your first client</Link
                        >
                        and you'll come straight back here, or choose <em>Someone else</em> to type a name.
                    </div>
                    <template v-else>
                        <ClientPicker v-model="form.client_id" :clients="clients" :invalid="!!form.errors.client_id" />
                        <p v-if="form.errors.client_id" class="err" role="alert">{{ form.errors.client_id }}</p>
                        <dl v-if="client" class="mt-4 grid gap-x-6 gap-y-3 rounded-lg bg-muted/60 p-4 text-sm sm:grid-cols-3">
                            <div class="min-w-0">
                                <dt class="text-xs text-muted-foreground">Email</dt>
                                <dd class="truncate">{{ client.email || '—' }}</dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="text-xs text-muted-foreground">Address</dt>
                                <dd class="truncate">{{ clientAddress || '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">Currency</dt>
                                <dd>{{ currency }}</dd>
                            </div>
                        </dl>
                    </template>
                </section>

                <!-- Details -->
                <section class="panel rise" style="--i: 2" aria-labelledby="h-det">
                    <h2 id="h-det" class="text-lg font-semibold sm:mb-4" :class="detailsFolded ? 'max-sm:sr-only' : 'max-sm:mb-4'">Details</h2>
                    <button
                        v-if="detailsFolded"
                        type="button"
                        class="flex w-full items-center gap-3 text-left sm:hidden"
                        aria-expanded="false"
                        data-test="open-details"
                        @click="detailsOpen = true"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="num block truncate font-medium">{{ form.invoice_number || `${Noun} number` }}</span>
                            <span class="block text-sm text-muted-foreground"
                                >{{ formatDate(form.date) }} · {{ isEstimate ? 'valid to' : 'due' }}
                                {{ formatDate(isEstimate ? form.valid_until : form.due_date) }}</span
                            >
                        </span>
                        <span class="flex items-center gap-1.5 text-sm font-medium text-primary"><Pencil class="ic" />Edit</span>
                    </button>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" :class="detailsFolded && 'max-sm:hidden'">
                        <div>
                            <label for="e-num" class="lbl">{{ Noun }} number</label>
                            <input
                                id="e-num"
                                v-model="form.invoice_number"
                                class="field num"
                                :class="(duplicateNumber || form.errors.invoice_number) && 'field-err'"
                            />
                            <p v-if="duplicateNumber" class="err flex items-center gap-1.5" role="alert">
                                <CircleAlert class="ic" />An invoice or estimate already has this number.
                            </p>
                            <p v-else-if="form.errors.invoice_number" class="err" role="alert">{{ form.errors.invoice_number }}</p>
                        </div>
                        <div>
                            <label for="e-date" class="lbl">Issue date</label>
                            <input id="e-date" v-model="form.date" type="date" class="field" :class="form.errors.date && 'field-err'" />
                            <p v-if="form.errors.date" class="err">{{ form.errors.date }}</p>
                        </div>
                        <div v-if="isEstimate" class="lg:col-span-2">
                            <label for="e-valid" class="lbl">Valid until</label>
                            <input
                                id="e-valid"
                                v-model="form.valid_until"
                                type="date"
                                class="field"
                                :class="(dueBeforeIssue || form.errors.valid_until) && 'field-err'"
                            />
                            <p v-if="dueBeforeIssue" class="err" role="alert">Can't be before the issue date.</p>
                            <p v-else-if="form.errors.valid_until" class="err">{{ form.errors.valid_until }}</p>
                        </div>
                        <div v-if="!isEstimate">
                            <label for="e-terms" class="lbl">Payment terms</label>
                            <SelectField id="e-terms" v-model="termsChoice"
                                ><option v-for="t in TERMS" :key="t.value" :value="t.value">{{ t.label }}</option></SelectField
                            >
                        </div>
                        <div v-if="!isEstimate">
                            <label :for="termsChoice === 'custom' ? 'e-due' : undefined" class="lbl">Due date</label>
                            <input
                                v-if="termsChoice === 'custom'"
                                id="e-due"
                                v-model="form.due_date"
                                type="date"
                                class="field"
                                :class="(dueBeforeIssue || form.errors.due_date) && 'field-err'"
                            />
                            <div v-else class="flex h-[38px] items-center text-sm font-medium">{{ formatDate(form.due_date) }}</div>
                            <p v-if="dueBeforeIssue" class="err" role="alert">Due date can't be before the issue date.</p>
                            <p v-else-if="form.errors.due_date" class="err">{{ form.errors.due_date }}</p>
                        </div>
                    </div>
                    <details
                        class="group mt-4"
                        :class="detailsFolded && 'max-sm:hidden'"
                        :open="!!form.po_number || !!form.errors.po_number || !!form.errors.from_name || undefined"
                    >
                        <summary
                            class="flex w-max cursor-pointer list-none items-center gap-1.5 text-sm font-medium text-muted-foreground hover:text-foreground"
                        >
                            <ChevronDown class="ic transition-transform group-open:rotate-180" />More options
                        </summary>
                        <div class="mt-3 grid gap-4 sm:grid-cols-2">
                            <div class="fld">
                                <label for="e-po" class="lbl">PO number <span class="font-normal text-muted-foreground">(optional)</span></label
                                ><input id="e-po" v-model="form.po_number" class="field" placeholder="e.g. PO-4471" />
                                <p v-if="form.errors.po_number" class="err" role="alert">{{ form.errors.po_number }}</p>
                            </div>
                            <div class="fld">
                                <label for="e-from" class="lbl">From</label><input id="e-from" v-model="form.from_name" class="field" />
                                <p v-if="form.errors.from_name" class="err" role="alert">{{ form.errors.from_name }}</p>
                            </div>
                        </div>
                    </details>
                </section>

                <!-- Line items -->
                <section class="panel rise" style="--i: 3" aria-labelledby="h-items">
                    <div class="mb-3 flex items-center gap-3">
                        <h2 id="h-items" class="text-lg font-semibold">Line items</h2>
                        <span class="ml-auto hidden text-xs text-muted-foreground md:inline">Enter in Rate adds a line</span>
                        <label class="flex items-center gap-2 text-sm text-muted-foreground max-md:ml-auto"
                            >Charge by<SelectField v-model="form.quantity_label" data-test="quantity-label" class="w-28"
                                ><option v-for="(label, value) in quantityLabels" :key="value" :value="value">{{ label }}</option></SelectField
                            ></label
                        >
                    </div>
                    <div v-if="legacyTax > 0" class="mb-3 flex items-start gap-2 rounded-lg bg-muted/60 px-3 py-2 text-xs text-muted-foreground">
                        <Info class="ic mt-0.5 shrink-0" />This {{ noun }} uses one {{ legacyTax }}% tax for everything. Choose a tax on a line to
                        switch to per-line taxes.
                    </div>
                    <!-- One row when there's room; numbers under the description when there isn't (container query) -->
                    <div class="@container">
                        <div
                            class="hidden grid-cols-[minmax(0,1fr)_64px_104px_128px_96px_36px] gap-3 border-b border-border pb-2 text-xs font-medium text-muted-foreground @3xl:grid"
                        >
                            <span>Description</span><span class="text-right">{{ qtyLabel }}</span
                            ><span class="text-right">Rate</span><span>Tax</span><span class="text-right">Amount</span><span></span>
                        </div>
                        <div ref="itemsEl" class="divide-y divide-border">
                            <div
                                v-for="(item, i) in form.items"
                                :key="i"
                                class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_36px] items-start gap-x-3 gap-y-2 py-3 @lg:grid-cols-[72px_104px_minmax(0,1fr)_96px_36px] @3xl:grid-cols-[minmax(0,1fr)_64px_104px_128px_96px_36px]"
                            >
                                <div class="col-span-3 @lg:col-span-4 @3xl:col-span-1">
                                    <textarea
                                        v-model="item.description"
                                        rows="1"
                                        class="field resize-none overflow-hidden"
                                        :class="form.errors[`items.${i}.description`] && 'field-err'"
                                        placeholder="What did you do?"
                                        :aria-label="`Line ${i + 1} description`"
                                        @input="grow"
                                    ></textarea>
                                    <p v-if="form.errors[`items.${i}.description`]" class="err" role="alert">
                                        {{ form.errors[`items.${i}.description`] }}
                                    </p>
                                </div>
                                <button type="button" class="btn-icon @3xl:order-last" :aria-label="`Remove line ${i + 1}`" @click="removeItem(i)">
                                    <X class="ic" />
                                </button>
                                <div>
                                    <span class="mb-1 block text-xs text-muted-foreground @3xl:hidden">{{ qtyLabel }}</span><input
                                        v-model="item.quantity"
                                        inputmode="decimal"
                                        class="field num text-right"
                                        :class="form.errors[`items.${i}.quantity`] && 'field-err'"
                                        :aria-label="`Line ${i + 1} quantity`"
                                    />
                                </div>
                                <div>
                                    <span class="mb-1 block text-xs text-muted-foreground @3xl:hidden">Rate</span
                                    ><input
                                        v-model="item.rate"
                                        inputmode="decimal"
                                        class="field num text-right"
                                        :class="form.errors[`items.${i}.rate`] && 'field-err'"
                                        placeholder="0.00"
                                        :aria-label="`Line ${i + 1} rate`"
                                        @keydown.enter.prevent="i === form.items.length - 1 ? addItem() : null"
                                    />
                                </div>
                                <div class="order-last col-span-3 @lg:order-none @lg:col-span-1">
                                    <span class="mb-1 block text-xs text-muted-foreground @3xl:hidden">Tax</span>
                                    <SelectField
                                        v-model="item.tax_code"
                                        :aria-label="`Line ${i + 1} tax`"
                                        :class="form.errors[`items.${i}.tax_code`] && 'field-err'"
                                    >
                                        <option :value="null" disabled>Choose tax</option>
                                        <option v-for="t in taxOptions" :key="t.value" :value="t.value">{{ t.label }}</option>
                                    </SelectField>
                                </div>
                                <div class="min-w-0 text-right">
                                    <span class="mb-1 block text-xs text-muted-foreground @3xl:hidden">Amount</span
                                    ><span class="num block py-[9px] text-sm/5 font-medium break-all">{{
                                        formatMoney(num(item.quantity) * num(item.rate), currency)
                                    }}</span>
                                </div>
                                <p v-if="lineErrors(i)" class="err order-last col-span-full mt-0!" role="alert">{{ lineErrors(i) }}</p>
                            </div>
                        </div>
                    </div>
                    <p v-if="form.errors.items" class="err" role="alert">{{ form.errors.items }}</p>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <button type="button" class="btn-ghost text-primary" @click="addItem()"><Plus class="ic" />Add line</button>
                        <DropdownMenuRoot v-if="products.length" @update:open="(o) => o && (productQuery = '')">
                            <DropdownMenuTrigger class="btn-ghost"
                                ><BookOpen class="ic" />From catalogue<ChevronDown class="ic text-muted-foreground"
                            /></DropdownMenuTrigger>
                            <DropdownMenuPortal>
                                <DropdownMenuContent align="start" :side-offset="6" class="menu pop max-h-80 w-80 overflow-y-auto">
                                    <div v-if="products.length > 8" class="p-1.5">
                                        <input
                                            v-model="productQuery"
                                            class="field h-9"
                                            placeholder="Search products and services"
                                            aria-label="Search catalogue"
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
                        <Link v-else :href="productsRoutes.index().url" class="btn-ghost text-muted-foreground"
                            ><BookOpen class="ic" />Save things you sell often</Link
                        >
                    </div>
                </section>

                <!-- Notes and totals -->
                <section
                    class="panel rise grid grid-cols-1 gap-6 md:grid-cols-[minmax(0,1fr)_minmax(0,300px)]"
                    style="--i: 4"
                    aria-label="Notes and totals"
                >
                    <div class="grid grid-cols-1 content-start gap-4">
                        <div class="fld" :class="!shows('notes') && 'max-md:hidden'">
                            <label for="e-notes" class="lbl">Notes <span class="font-normal text-muted-foreground">(shown to client)</span></label
                            ><textarea id="e-notes" v-model="form.notes" rows="3" class="field"></textarea>
                            <p v-if="form.errors.notes" class="err" role="alert">{{ form.errors.notes }}</p>
                        </div>
                        <div class="fld" :class="!shows('terms') && 'max-md:hidden'">
                            <label for="e-tt" class="lbl">Terms</label
                            ><textarea
                                id="e-tt"
                                v-model="form.terms"
                                rows="2"
                                class="field"
                                placeholder="e.g. Payment by e-transfer to you@example.com"
                            ></textarea>
                            <p v-if="form.errors.terms" class="err" role="alert">{{ form.errors.terms }}</p>
                        </div>
                        <div v-if="closedExtras.length" class="flex flex-wrap gap-1 md:hidden">
                            <button
                                v-for="x in closedExtras"
                                :key="x.key"
                                type="button"
                                class="btn-ghost max-w-full px-2 text-primary"
                                :data-test="`open-${x.key}`"
                                @click="openExtra(x.key)"
                            >
                                <component :is="x.text ? Pencil : Plus" class="ic shrink-0" />{{ x.label
                                }}<span v-if="x.text" class="min-w-0 truncate font-normal text-muted-foreground">{{ x.text }}</span>
                            </button>
                        </div>
                    </div>
                    <div class="grid content-start gap-3 text-sm break-all">
                        <div class="flex items-center justify-between">
                            <span class="text-muted-foreground">Subtotal</span
                            ><span class="num font-medium">{{ formatMoney(totals.subtotal, currency) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-3" :class="!shows('discount') && 'max-md:hidden'">
                            <label for="e-disc" class="text-muted-foreground">Discount</label>
                            <div class="flex w-40 gap-1">
                                <input
                                    id="e-disc"
                                    v-model="form.discount"
                                    inputmode="decimal"
                                    class="field num min-w-0 flex-1 text-right"
                                    :class="form.errors.discount && 'field-err'"
                                />
                                <select v-model="form.discount_type" class="field w-16 px-2" aria-label="Discount type">
                                    <option value="percent">%</option>
                                    <option value="amount">{{ currencySymbol(currency) }}</option>
                                </select>
                            </div>
                        </div>
                        <p v-if="form.errors.discount" class="err -mt-2! text-right break-normal" role="alert">{{ form.errors.discount }}</p>
                        <div v-if="usesCustomTax" class="grid gap-2 rounded-lg bg-muted/60 p-3">
                            <span class="text-xs font-medium text-muted-foreground">Custom rate</span>
                            <div class="flex gap-2">
                                <input
                                    id="e-taxname"
                                    v-model="form.tax_name"
                                    class="field min-w-0 flex-1"
                                    maxlength="40"
                                    placeholder="Tax"
                                    aria-label="Custom tax name"
                                />
                                <div class="relative w-24">
                                    <input
                                        id="e-taxrate"
                                        v-model="form.tax_percent"
                                        inputmode="decimal"
                                        class="field num pr-7 text-right"
                                        :class="form.errors.tax_percent && 'field-err'"
                                        aria-label="Custom tax rate"
                                    /><span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-muted-foreground">%</span>
                                </div>
                            </div>
                            <p v-if="form.errors.tax_percent" class="err" role="alert">{{ form.errors.tax_percent }}</p>
                        </div>
                        <div v-for="t in totals.taxes" :key="t.label" class="flex items-center justify-between">
                            <span class="text-muted-foreground">{{ t.label }}</span><span class="num">{{ formatMoney(t.amount, currency) }}</span>
                        </div>
                        <div v-if="!totals.taxes.length" class="flex items-center justify-between text-xs text-muted-foreground">
                            <span>Tax</span><span class="num">{{ formatMoney(0, currency) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-3" :class="!shows('shipping') && 'max-md:hidden'">
                            <label for="e-ship" class="text-muted-foreground">Shipping</label
                            ><input
                                id="e-ship"
                                v-model="form.shipping"
                                inputmode="decimal"
                                class="field num w-28 text-right"
                                :class="form.errors.shipping && 'field-err'"
                            />
                        </div>
                        <p v-if="form.errors.shipping" class="err -mt-2! text-right break-normal" role="alert">{{ form.errors.shipping }}</p>
                        <div class="mt-1 flex items-end justify-between border-t border-border pt-3">
                            <span class="font-semibold">Total</span>
                            <span class="text-right"
                                ><span class="num block text-2xl font-semibold tracking-tight">{{ formatMoney(totals.total, currency) }}</span
                                ><span class="text-xs text-muted-foreground">{{ currency }}</span></span
                            >
                        </div>
                    </div>
                </section>
            </form>

            <!-- Live preview (wide screens) -->
            <aside class="rise hidden xl:block" style="--i: 2" aria-label="Live preview">
                <div class="sticky top-0">
                    <div class="mb-3 flex items-center justify-between">
                        <span class="text-sm font-medium">Live preview</span><span class="text-xs text-muted-foreground">What your client sees</span>
                    </div>
                    <InvoicePaper
                        :invoice="paperInvoice"
                        :client="client"
                        :totals="totals"
                        :currency="currency"
                        :business="business"
                        :kind="kind"
                        :tax-codes="taxCodes"
                    />
                </div>
            </aside>
        </div>

        <div class="h-20 md:hidden" aria-hidden="true"></div>

        <!-- Phone: total + save above the tab bar -->
        <div class="floatbar fixed inset-x-3 bottom-[84px] z-20 md:hidden">
            <button type="button" class="min-w-0 flex-1 text-left" @click="preview = true">
                <span class="block text-xs text-muted-foreground">Total, tap to see</span>
                <span class="num block truncate text-lg font-semibold">{{ formatMoney(totals.total, currency) }}</span>
            </button>
            <button v-if="isDraft" type="button" class="btn-secondary btn-sm" :disabled="form.processing" @click="submit('draft')">Save</button>
            <button type="button" class="btn-primary btn-sm" :disabled="form.processing" @click="isDraft ? finishDraft() : submit()">
                <Send v-if="isDraft" class="ic" />{{ isDraft ? (canEmailInvoice ? 'Review email' : 'Mark sent (no email)') : 'Save' }}
            </button>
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
