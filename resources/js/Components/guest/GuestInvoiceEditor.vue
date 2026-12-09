<script setup lang="ts">
// The free invoice editor (no account needed): form, live preview and PDF download.
// Used on the home page.
import InvoicePaper from '@/Components/invoice/InvoicePaper.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import { clearGuestDraft, dataUrlToFile, fileToDataUrl, loadGuestDraft, saveGuestDraft } from '@/lib/guestDraft';
import { currencySymbol, formatMoney } from '@/lib/money';
import { calculateTotals } from '@/lib/totals';
import { register } from '@/routes';
import { download } from '@/routes/guest-invoice';
import type { LineItem, TaxCodes } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { CircleCheck, Download, Plus, RotateCcw, Trash2 } from 'lucide-vue-next';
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
    discount: 0 as number | string,
    discount_type: 'percent' as 'percent' | 'amount',
    amount_paid: 0 as number | string,
    shipping: 0,
    tax_percent: 0,
    tax_name: '',
    notes: '',
    terms: '',
    items: [newItem()],
});
type GuestForm = ReturnType<typeof blankForm>;
const withoutKeys = (f: GuestForm) => JSON.stringify({ ...f, items: f.items.map((item) => ({ ...item, key: 0 })) });
const blank = withoutKeys(blankForm());
const form = ref(blankForm());
/** The logo as a data: URL, so it can be kept with the draft and shown in the preview. */
const logoUrl = ref('');
const logoInput = ref<HTMLInputElement | null>(null);
const draftNotice = ref('');
const confirmStartOver = ref(false);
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
const termsChoice = computed({
    get: () => (customTerms.value ? 'custom' : form.value.payment_terms),
    set: (choice: string) => {
        customTerms.value = choice === 'custom';
        form.value.payment_terms = customTerms.value ? '' : choice;
        applyTerms();
    },
});

// Pick up where the visitor left off: the draft lives only in this browser.
const saved = loadGuestDraft<GuestForm>();
if (saved) {
    const items = saved.form.items.map((item) => ({ ...newItem(), ...item, key: nextItemKey++ }));
    form.value = { ...blankForm(), ...saved.form, items: items.length ? items : [newItem()] };
    invoiceTax.value = saved.invoiceTax;
    logoUrl.value = saved.logo ?? '';
    moreFields.value = Boolean(form.value.ship_to || form.value.po_number);
    customTerms.value = Boolean(form.value.payment_terms) && !(form.value.payment_terms in paymentTerms);
}

let saveTimer: number | undefined;
watch(
    [form, invoiceTax, logoUrl],
    () => {
        window.clearTimeout(saveTimer);
        saveTimer = window.setTimeout(() => {
            // Nothing typed yet (or just started over): keep nothing.
            if (withoutKeys(form.value) === blank && invoiceTax.value === 'none' && !logoUrl.value) {
                clearGuestDraft();
                draftNotice.value = '';
                return;
            }

            const result = saveGuestDraft({ form: form.value, invoiceTax: invoiceTax.value, logo: logoUrl.value || null });
            draftNotice.value =
                result === 'saved-without-logo'
                    ? 'Your browser is out of space, so the logo won’t be remembered next time.'
                    : result === 'failed'
                      ? 'This browser isn’t letting us save your invoice. Download it before you leave.'
                      : '';
        }, 400);
    },
    { deep: true },
);
onUnmounted(() => window.clearTimeout(saveTimer));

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

function startOver() {
    form.value = blankForm();
    invoiceTax.value = 'none';
    showOverrides.value = false;
    moreFields.value = false;
    customTerms.value = false;
    removeLogo();
    error.value = '';
    clearGuestDraft(); // the watcher then sees a blank form and keeps nothing
}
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
const business = computed(() => ({
    name: form.value.from_name,
    address: form.value.from_address.split(/\r?\n/).filter(Boolean),
    tax_number: form.value.tax_number,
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
            <button class="btn-ghost" type="button" @click="confirmStartOver = true">
                <RotateCcw class="ic" aria-hidden="true" />Start new invoice
            </button>
        </div>
        <p v-if="draftNotice" role="status" class="panel mb-5 p-3 text-sm text-muted-foreground">{{ draftNotice }}</p>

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
                            <label class="block text-sm">GST/HST number<input v-model="form.tax_number" class="field mt-1" maxlength="60" /></label>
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
                                >Client name *<input v-model="form.to_name" class="field mt-1" required maxlength="160"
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
                            >Invoice number *<input v-model="form.invoice_number" class="field mt-1" required maxlength="60"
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
                            >Issue date *<input id="guest-date" v-model="form.date" type="date" class="field mt-1" required
                        /></label>
                        <label class="min-w-0 text-sm"
                            >Payment terms<select id="guest-terms" v-model="termsChoice" class="field mt-1">
                                <option value="">None</option>
                                <option v-for="label in Object.keys(paymentTerms)" :key="label" :value="label">{{ label }}</option>
                                <option value="custom">Custom…</option>
                            </select></label
                        >
                        <label class="min-w-0 text-sm"
                            >Due date<input id="guest-due" v-model="form.due_date" type="date" class="field mt-1" :min="form.date"
                        /></label>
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
                        <button class="btn-secondary" type="button" :disabled="form.items.length >= 30" @click="addItem">
                            <Plus class="ic" aria-hidden="true" />Add line item
                        </button>
                    </div>
                    <div
                        v-for="(item, index) in form.items"
                        :key="item.key"
                        class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto_44px] items-end gap-2 border-b border-border py-3 xl:grid-cols-[minmax(0,2fr)_minmax(0,65px)_minmax(0,90px)_auto_44px]"
                    >
                        <label class="col-span-4 min-w-0 text-sm xl:col-span-1">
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
                            Qty *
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
                        <div class="pb-2 text-right text-sm font-medium tabular-nums">
                            <span class="block text-xs font-normal text-muted-foreground">Amount</span>
                            {{ formatMoney(taxes.lines[index], form.currency) }}
                        </div>
                        <button
                            v-if="form.items.length > 1"
                            class="btn-icon mb-1"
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
                                <option v-for="(tax, code) in taxCodes" :key="code" :value="code">{{ tax.label }}</option>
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
                            <select v-model="invoiceTax" class="field mt-1">
                                <option v-for="(tax, code) in taxCodes" :key="code" :value="code">{{ tax.label }}</option>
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
        v-model:open="confirmStartOver"
        title="Start a new invoice?"
        description="This clears everything you've entered, including the logo. Download the PDF first if you need it."
        confirm-label="Clear and start new"
        @confirm="startOver"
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
            Create a free account to keep a history of future invoices and manage your clients.
        </p>
        <div class="mt-6 grid gap-2 sm:flex sm:flex-wrap">
            <Link :href="register().url" class="btn-primary h-11 w-full sm:w-auto">Create a free account</Link>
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
