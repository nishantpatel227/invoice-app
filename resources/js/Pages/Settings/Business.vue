<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { BellRing, Building2, CircleDollarSign, CreditCard, Hash, ImageUp, Mail, Plus, Receipt, Trash2, X } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Field from '@/Components/ui/Field.vue';
import SelectField from '@/Components/ui/SelectField.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import CopyLink from '@/Components/documents/CopyLink.vue';
import { usePlanFeature } from '@/lib/can';
import type { TaxCodes } from '@/types';
import businessRoutes from '@/routes/business';

interface BusinessSettings {
    name: string;
    business_email: string | null;
    phone: string | null;
    website: string | null;
    address_line1: string | null;
    address_line2: string | null;
    city: string | null;
    province: string | null;
    postal_code: string | null;
    country: string | null;
    tax_number: string | null;
    default_currency: string | null;
    timezone: string | null;
    default_terms_days: number | null;
    default_tax_code: string | null;
    custom_tax_name: string | null;
    custom_tax_rate: number | null;
    default_notes: string | null;
    default_terms: string | null;
    invoice_prefix: string | null;
    estimate_prefix: string | null;
    number_padding: number | null;
    reminders_enabled: boolean | null;
    reminder_days: number[] | null;
    reminder_before_days: number | null;
    late_fee: number | null;
    late_fee_type: 'percent' | 'amount';
    late_fee_days: number;
    late_fee_auto: boolean;
    email_subject: string | null;
    email_message: string | null;
    logo_url: string | null;
    stripe_key_set: boolean;
    stripe_connected: boolean;
    stripe_webhook_set: boolean;
}

const props = defineProps<{
    business: BusinessSettings;
    nextNumbers: { invoice: string; estimate: string };
    webhookUrl: string;
    provinces: Record<string, string>;
    taxCodes: TaxCodes;
    timezones: string[];
    canManage?: boolean;
}>();

const b = props.business;
const form = useForm({
    name: b.name,
    business_email: b.business_email ?? '',
    phone: b.phone ?? '',
    website: b.website ?? '',
    address_line1: b.address_line1 ?? '',
    address_line2: b.address_line2 ?? '',
    city: b.city ?? '',
    province: b.province ?? '',
    postal_code: b.postal_code ?? '',
    country: b.country ?? 'Canada',
    tax_number: b.tax_number ?? '',
    default_currency: b.default_currency ?? 'CAD',
    timezone: b.timezone,
    default_terms_days: b.default_terms_days ?? 14,
    default_tax_code: (b.default_tax_code ?? null) as string | null,
    custom_tax_name: b.custom_tax_name ?? '',
    custom_tax_rate: (b.custom_tax_rate ?? '') as number | string,
    default_notes: b.default_notes ?? '',
    default_terms: b.default_terms ?? '',
    invoice_prefix: b.invoice_prefix ?? 'INV-',
    estimate_prefix: b.estimate_prefix ?? 'EST-',
    number_padding: b.number_padding ?? 5,
    reminders_enabled: !!b.reminders_enabled,
    reminder_before_days: b.reminder_before_days,
    late_fee: (b.late_fee ?? '') as number | string,
    late_fee_type: b.late_fee_type,
    late_fee_days: b.late_fee_days,
    late_fee_auto: b.late_fee_auto,
    reminder_days: [...(b.reminder_days ?? [3, 10, 30])],
    email_subject: b.email_subject ?? '',
    email_message: b.email_message ?? '',
});
// One short section at a time; an error opens the section it's in
const tabs = { business: 'Business', invoices: 'Invoices', emails: 'Emails', payments: 'Payments' };
const tab = ref<keyof typeof tabs>('business');
const formEl = ref<HTMLFormElement | null>(null);
const save = () =>
    form.put(businessRoutes.update().url, {
        preserveScroll: true,
        onError: () =>
            nextTick(() => {
                const section = formEl.value?.querySelector('.err')?.closest<HTMLElement>('[data-tab]');
                if (section) tab.value = section.dataset.tab as keyof typeof tabs;
            }),
    });

// Number preview as you type
const preview = (prefix: string) =>
    prefix.replace('{YYYY}', String(new Date().getFullYear())) + '1'.padStart(Math.min(8, Number(form.number_padding) || 1), '0');

const canLateFee = usePlanFeature('late_fees');
const canRemind = usePlanFeature('reminders');

// Reminder steps
const beforeDays = [1, 2, 3, 5, 7, 14];
const newDay = ref('');
function addDay() {
    const d = parseInt(newDay.value, 10);
    if (d > 0 && d <= 365 && !form.reminder_days.includes(d) && form.reminder_days.length < 5)
        form.reminder_days = [...form.reminder_days, d].sort((x, y) => x - y);
    newDay.value = '';
}

// Logo
const logoInput = ref<HTMLInputElement | null>(null);
const logoForm = useForm<{ logo: File | null }>({ logo: null });
function uploadLogo(e: Event) {
    const input = e.target as HTMLInputElement;
    logoForm.logo = input.files?.[0] ?? null;
    logoForm.post(businessRoutes.logo().url, { preserveScroll: true, forceFormData: true, onFinish: () => (input.value = '') });
}
const removeLogo = () => router.delete(businessRoutes.logo.destroy().url, { preserveScroll: true });

// Stripe
const stripe = useForm({ stripe_secret: '', stripe_webhook_secret: '' });
const saveStripe = () => stripe.put(businessRoutes.stripe().url, { preserveScroll: true, onSuccess: () => stripe.reset() });
const disconnecting = ref(false);
const disconnect = () =>
    router.put(businessRoutes.stripe().url, { disconnect: true }, { preserveScroll: true, onFinish: () => (disconnecting.value = false) });

const placeholders = ['{client}', '{number}', '{amount}', '{due}', '{business}', '{type}', '{type_lower}'];
const isCanada = computed(() => !form.country || form.country.trim().toLowerCase() === 'canada');
</script>

<template>
    <AuthenticatedLayout
        title="Business settings"
        :crumbs="[{ label: 'Settings' }]"
        :subtitle="
            canManage
                ? 'What appears on your invoices and emails, and how numbers, taxes and reminders work.'
                : 'Only the team owner can change these.'
        "
    >
        <div class="seg mb-5 sm:w-max" role="tablist" aria-label="Settings">
            <button
                v-for="(label, key) in tabs"
                :key="key"
                type="button"
                role="tab"
                :aria-selected="tab === key"
                :class="{ on: tab === key }"
                :data-test="`tab-${key}`"
                @click="tab = key"
            >
                {{ label }}
            </button>
        </div>

        <form ref="formEl" class="grid max-w-4xl gap-stack" novalidate @submit.prevent="save">
            <fieldset :disabled="!canManage" class="contents">
                <!-- Business -->
                <section v-show="tab === 'business'" data-tab="business" class="panel rise" aria-labelledby="h-biz">
                    <h2 id="h-biz" class="flex items-center gap-2 text-lg font-semibold">
                        <Building2 class="h-5 w-5 text-muted-foreground" />Your business
                    </h2>
                    <p class="mb-5 text-sm text-muted-foreground">Shown at the top of every invoice, estimate and PDF.</p>
                    <div class="mb-5 flex flex-wrap items-center gap-4">
                        <div class="grid h-20 w-40 place-items-center overflow-hidden rounded-md border border-dashed border-border bg-muted/40">
                            <img v-if="business.logo_url" :src="business.logo_url" alt="Your logo" class="max-h-16 max-w-36 object-contain" />
                            <ImageUp v-else class="h-6 w-6 text-muted-foreground" />
                        </div>
                        <div v-if="canManage" class="grid gap-2">
                            <div class="flex gap-2">
                                <button type="button" class="btn-secondary btn-sm" :disabled="logoForm.processing" @click="logoInput?.click()">
                                    <ImageUp class="ic" />{{ business.logo_url ? 'Change logo' : 'Upload logo' }}
                                </button>
                                <button v-if="business.logo_url" type="button" class="btn-ghost btn-sm text-muted-foreground" @click="removeLogo">
                                    <Trash2 class="ic" />Remove
                                </button>
                            </div>
                            <p class="hint">PNG, JPG or WebP, up to 2 MB. A wide logo on a transparent background looks best.</p>
                            <p v-if="logoForm.errors.logo" class="err" role="alert">{{ logoForm.errors.logo }}</p>
                            <input ref="logoInput" type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="uploadLogo" />
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <Field label="Business name" for="b-name" :error="form.errors.name" class="sm:col-span-2"
                            ><input id="b-name" v-model="form.name" class="field" required autocomplete="organization"
                        /></Field>
                        <Field
                            label="Email for replies"
                            for="b-email"
                            :error="form.errors.business_email"
                            hint="Client replies to invoice emails go here."
                            ><input id="b-email" v-model="form.business_email" type="email" class="field" autocomplete="email"
                        /></Field>
                        <Field label="Phone" for="b-phone" optional :error="form.errors.phone"
                            ><input id="b-phone" v-model="form.phone" class="field" autocomplete="tel"
                        /></Field>
                        <Field label="Website" for="b-web" optional :error="form.errors.website" class="sm:col-span-2"
                            ><input id="b-web" v-model="form.website" class="field" placeholder="example.com"
                        /></Field>
                        <Field label="Address" for="b-a1" :error="form.errors.address_line1" class="sm:col-span-2"
                            ><input id="b-a1" v-model="form.address_line1" class="field" autocomplete="address-line1"
                        /></Field>
                        <Field for="b-a2" :error="form.errors.address_line2" class="sm:col-span-2"
                            ><input
                                id="b-a2"
                                v-model="form.address_line2"
                                class="field"
                                placeholder="Suite, unit (optional)"
                                aria-label="Address line 2"
                                autocomplete="address-line2"
                        /></Field>
                        <Field label="City" for="b-city" :error="form.errors.city"
                            ><input id="b-city" v-model="form.city" class="field" autocomplete="address-level2"
                        /></Field>
                        <Field :label="isCanada ? 'Province' : 'Province or state'" for="b-prov" :error="form.errors.province">
                            <SelectField v-if="isCanada" id="b-prov" v-model="form.province"
                                ><option value="">Choose…</option>
                                <option v-for="(name, code) in provinces" :key="code" :value="code">{{ name }}</option></SelectField
                            >
                            <input v-else id="b-prov" v-model="form.province" class="field" />
                        </Field>
                        <Field label="Postal code" for="b-postal" :error="form.errors.postal_code"
                            ><input id="b-postal" v-model="form.postal_code" class="field" autocomplete="postal-code"
                        /></Field>
                        <Field label="Country" for="b-country" :error="form.errors.country"
                            ><input id="b-country" v-model="form.country" class="field" autocomplete="country-name"
                        /></Field>
                        <Field
                            label="Time zone"
                            for="b-zone"
                            :error="form.errors.timezone"
                            hint="Decides when an invoice becomes overdue and the date on new ones."
                        >
                            <SelectField id="b-zone" v-model="form.timezone"
                                ><option :value="null">From my province</option>
                                <option v-for="z in timezones" :key="z" :value="z">{{ z.replaceAll('_', ' ') }}</option></SelectField
                            >
                        </Field>
                        <Field
                            :label="isCanada ? 'GST/HST number' : 'Tax number'"
                            for="b-tax"
                            optional
                            :error="form.errors.tax_number"
                            :hint="
                                isCanada ? 'Printed on invoices. Required in Canada once you charge GST/HST.' : 'Printed on invoices and statements.'
                            "
                            class="sm:col-span-2"
                            ><input id="b-tax" v-model="form.tax_number" class="field num" placeholder="123456789 RT0001"
                        /></Field>
                    </div>
                </section>

                <!-- Defaults -->
                <section v-show="tab === 'invoices'" data-tab="invoices" class="panel rise" aria-labelledby="h-def">
                    <h2 id="h-def" class="flex items-center gap-2 text-lg font-semibold">
                        <Receipt class="h-5 w-5 text-muted-foreground" />New invoice defaults
                    </h2>
                    <p class="mb-5 text-sm text-muted-foreground">Filled in for you on each new invoice. You can still change them per invoice.</p>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <Field label="Currency" for="d-cur" :error="form.errors.default_currency"
                            ><input id="d-cur" v-model="form.default_currency" class="field uppercase" maxlength="3"
                        /></Field>
                        <Field label="Payment due" for="d-terms" :error="form.errors.default_terms_days">
                            <div class="relative">
                                <input id="d-terms" v-model="form.default_terms_days" type="number" min="0" max="365" class="field num pr-24" /><span
                                    class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-sm text-muted-foreground"
                                    >days after</span
                                >
                            </div>
                        </Field>
                        <Field label="Tax" for="d-tax" :error="form.errors.default_tax_code" hint="Used when the client has no province.">
                            <SelectField id="d-tax" v-model="form.default_tax_code"
                                ><option :value="null">From my province</option>
                                <option v-for="(t, k) in taxCodes" :key="k" :value="k">{{ t.label }}</option></SelectField
                            >
                        </Field>
                        <template v-if="form.default_tax_code === 'custom'">
                            <Field label="Tax name" for="d-ctn" :error="form.errors.custom_tax_name" hint="For example VAT or Sales tax.">
                                <input id="d-ctn" v-model="form.custom_tax_name" class="field" maxlength="40" placeholder="Tax" />
                            </Field>
                            <Field label="Rate" for="d-ctr" :error="form.errors.custom_tax_rate">
                                <div class="relative">
                                    <input id="d-ctr" v-model="form.custom_tax_rate" inputmode="decimal" class="field num pr-8" /><span
                                        class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-sm text-muted-foreground"
                                        >%</span
                                    >
                                </div>
                            </Field>
                        </template>
                        <Field label="Notes" for="d-notes" :error="form.errors.default_notes" class="sm:col-span-3">
                            <textarea
                                id="d-notes"
                                v-model="form.default_notes"
                                rows="2"
                                class="field"
                                placeholder="Thank you for your business!"
                            ></textarea>
                        </Field>
                        <Field label="Terms" for="d-tt" :error="form.errors.default_terms" class="sm:col-span-3">
                            <textarea
                                id="d-tt"
                                v-model="form.default_terms"
                                rows="2"
                                class="field"
                                placeholder="e.g. Pay by Interac e-Transfer to billing@example.com"
                            ></textarea>
                        </Field>
                    </div>
                </section>

                <!-- Numbering -->
                <section v-show="tab === 'invoices'" data-tab="invoices" class="panel rise" aria-labelledby="h-num">
                    <h2 id="h-num" class="flex items-center gap-2 text-lg font-semibold"><Hash class="h-5 w-5 text-muted-foreground" />Numbering</h2>
                    <p class="mb-5 text-sm text-muted-foreground">
                        Add <code class="rounded-sm bg-muted px-1">{YYYY}</code> to start each year’s numbers with the year.
                    </p>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <Field
                            label="Invoice prefix"
                            for="n-inv"
                            :error="form.errors.invoice_prefix"
                            :hint="`Next: ${nextNumbers.invoice} · format ${preview(form.invoice_prefix)}`"
                            ><input id="n-inv" v-model="form.invoice_prefix" class="field num"
                        /></Field>
                        <Field label="Estimate prefix" for="n-est" :error="form.errors.estimate_prefix" :hint="`Next: ${nextNumbers.estimate}`"
                            ><input id="n-est" v-model="form.estimate_prefix" class="field num"
                        /></Field>
                        <Field label="Digits" for="n-pad" :error="form.errors.number_padding"
                            ><input id="n-pad" v-model="form.number_padding" type="number" min="1" max="8" class="field num"
                        /></Field>
                    </div>
                </section>

                <!-- Late fees -->
                <section v-show="tab === 'invoices'" data-tab="invoices" class="panel rise" aria-labelledby="h-late">
                    <h2 id="h-late" class="flex items-center gap-2 text-lg font-semibold">
                        <CircleDollarSign class="h-5 w-5 text-muted-foreground" />Late fees
                    </h2>
                    <p class="mb-5 text-sm text-muted-foreground">
                        A one-time fee when an invoice is paid late. Put it in your terms first, so your client has agreed to it.
                        <template v-if="!canLateFee">Part of Pro.</template>
                    </p>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <Field label="Fee" for="lf-fee" :error="form.errors.late_fee">
                            <div class="flex gap-2">
                                <input id="lf-fee" v-model="form.late_fee" inputmode="decimal" class="field num min-w-0" placeholder="0" />
                                <SelectField v-model="form.late_fee_type" class="w-44 shrink-0" aria-label="Fee type"
                                    ><option value="percent">% of balance</option>
                                    <option value="amount">Fixed amount</option></SelectField
                                >
                            </div>
                        </Field>
                        <Field label="Charge it after" for="lf-days" :error="form.errors.late_fee_days">
                            <div class="relative">
                                <input id="lf-days" v-model="form.late_fee_days" type="number" min="1" max="365" class="field num pr-24" /><span
                                    class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-sm text-muted-foreground"
                                    >days late</span
                                >
                            </div>
                        </Field>
                    </div>
                    <label class="mt-4 flex items-start gap-2 text-sm font-medium"
                        ><input v-model="form.late_fee_auto" type="checkbox" class="check mt-0.5" /><span
                            >Add late fees automatically<span class="block font-normal text-muted-foreground"
                                >Off means you add them yourself. Invoices already that late are left alone.</span
                            ></span
                        ></label
                    >
                </section>

                <!-- Email -->
                <section v-show="tab === 'emails'" data-tab="emails" class="panel rise" aria-labelledby="h-mail">
                    <h2 id="h-mail" class="flex items-center gap-2 text-lg font-semibold">
                        <Mail class="h-5 w-5 text-muted-foreground" />Invoice email
                    </h2>
                    <p class="mb-5 text-sm text-muted-foreground">
                        The starting text when you email an invoice or estimate. Leave empty for ours. These fill in for you:
                        <span v-for="p in placeholders" :key="p" class="mr-1 inline-block rounded-sm bg-muted px-1 font-mono text-xs">{{ p }}</span>
                    </p>
                    <div class="grid gap-4">
                        <Field label="Subject" for="m-sub" :error="form.errors.email_subject"
                            ><input id="m-sub" v-model="form.email_subject" class="field" placeholder="{type} {number} from {business}"
                        /></Field>
                        <Field label="Message" for="m-msg" :error="form.errors.email_message">
                            <textarea
                                id="m-msg"
                                v-model="form.email_message"
                                rows="5"
                                class="field"
                                placeholder="Hi {client},&#10;&#10;Here is {type_lower} {number} for {amount}{due}.&#10;&#10;Thank you,&#10;{business}"
                            ></textarea>
                        </Field>
                    </div>
                </section>

                <!-- Reminders -->
                <section v-show="tab === 'emails'" data-tab="emails" class="panel rise" aria-labelledby="h-rem">
                    <h2 id="h-rem" class="flex items-center gap-2 text-lg font-semibold">
                        <BellRing class="h-5 w-5 text-muted-foreground" />Payment reminders
                    </h2>
                    <p class="mb-4 text-sm text-muted-foreground">
                        We email the client a polite reminder, each one once per invoice.
                        <template v-if="!canRemind">Part of Pro.</template>
                    </p>
                    <label class="mb-4 flex items-center gap-2 text-sm font-medium"
                        ><input v-model="form.reminders_enabled" type="checkbox" class="check" />Send reminders automatically</label
                    >
                    <Field label="Before it’s due" for="r-before" :error="form.errors.reminder_before_days" class="mb-4 max-w-56">
                        <SelectField id="r-before" v-model="form.reminder_before_days" :disabled="!form.reminders_enabled"
                            ><option :value="null">Don’t send</option>
                            <option v-for="d in beforeDays" :key="d" :value="d">{{ d }} {{ d === 1 ? 'day' : 'days' }} before</option></SelectField
                        >
                    </Field>
                    <div class="lbl mb-1.5">When it’s late</div>
                    <div class="flex flex-wrap items-center gap-2" :class="!form.reminders_enabled && 'opacity-50'">
                        <span
                            v-for="d in form.reminder_days"
                            :key="d"
                            class="inline-flex items-center gap-1 rounded-full bg-pill py-1 pr-1 pl-3 text-sm"
                        >
                            {{ d }} {{ d === 1 ? 'day' : 'days' }} late
                            <button
                                v-if="canManage"
                                type="button"
                                class="btn-icon h-6 w-6"
                                :aria-label="`Remove ${d} days`"
                                @click="form.reminder_days = form.reminder_days.filter((x) => x !== d)"
                            >
                                <X class="h-3.5 w-3.5" />
                            </button>
                        </span>
                        <span v-if="canManage && form.reminder_days.length < 5" class="inline-flex items-center gap-1">
                            <input
                                v-model="newDay"
                                type="number"
                                min="1"
                                max="365"
                                class="field num h-8 w-20"
                                placeholder="days"
                                aria-label="Days late"
                                @keydown.enter.prevent="addDay"
                            />
                            <button type="button" class="btn-ghost btn-sm" @click="addDay"><Plus class="ic" />Add</button>
                        </span>
                    </div>
                    <p v-if="form.errors.reminder_days" class="err">{{ form.errors.reminder_days }}</p>
                </section>
            </fieldset>

            <div
                v-if="canManage"
                v-show="tab !== 'payments' || form.isDirty"
                class="floatbar sticky bottom-[calc(var(--tabbar-h)+12px)] z-sticky md:bottom-4"
            >
                <span class="flex-1 text-sm text-muted-foreground" role="status">{{
                    form.isDirty ? 'Changes not saved yet' : 'Everything is saved'
                }}</span>
                <button type="submit" class="btn-primary" :disabled="form.processing || !form.isDirty">Save changes</button>
            </div>
        </form>

        <!-- Online payments: separate form, keys are never shown again -->
        <section v-show="tab === 'payments'" class="panel rise max-w-4xl" aria-labelledby="h-stripe">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 id="h-stripe" class="flex items-center gap-2 text-lg font-semibold">
                        <CreditCard class="h-5 w-5 text-muted-foreground" />Online payments
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Connect your own Stripe account and clients get a “Pay now” button on every invoice. Money goes straight to you.
                    </p>
                </div>
                <span class="badge" :class="business.stripe_connected ? 'b-paid' : 'b-draft'">{{
                    business.stripe_connected
                        ? 'Keys saved'
                        : business.stripe_key_set || business.stripe_webhook_set
                          ? 'Setup incomplete'
                          : 'Not connected'
                }}</span>
            </div>
            <template v-if="canManage">
                <p role="status" class="mt-3 text-sm font-medium">
                    <template v-if="business.stripe_connected">Both credentials are saved. Test a payment to verify the connection.</template>
                    <template v-else-if="business.stripe_key_set"
                        >API key saved. Add the webhook signing secret from the same Stripe account.</template
                    >
                    <template v-else-if="business.stripe_webhook_set"
                        >Webhook signing secret saved. Add the Stripe API key from the same account.</template
                    >
                    <template v-else>Save both credentials to enable online payments. You can save them separately.</template>
                </p>
                <ol class="mt-4 grid list-decimal gap-1.5 pl-5 text-sm text-muted-foreground">
                    <li>In Stripe, open Developers › API keys and copy the <b class="font-medium text-foreground">secret key</b>.</li>
                    <li>
                        Under Developers › Webhooks, add an endpoint with the address below, for the events
                        <code class="rounded-sm bg-muted px-1 text-xs">checkout.session.completed</code>,
                        <code class="rounded-sm bg-muted px-1 text-xs">checkout.session.async_payment_succeeded</code> and
                        <code class="rounded-sm bg-muted px-1 text-xs">checkout.session.expired</code>, and copy its
                        <b class="font-medium text-foreground">signing secret</b>.
                    </li>
                </ol>
                <div class="mt-4"><CopyLink :url="webhookUrl" label="Webhook address" /></div>
                <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="saveStripe">
                    <Field
                        label="Secret key"
                        for="s-key"
                        :error="stripe.errors.stripe_secret"
                        :hint="business.stripe_key_set ? 'Saved. Paste a new one to replace it.' : 'Secret or restricted API key (sk_ or rk_)'"
                        ><input
                            id="s-key"
                            v-model="stripe.stripe_secret"
                            type="password"
                            class="field num"
                            autocomplete="off"
                            :placeholder="business.stripe_key_set ? '••••••••••••' : 'sk_live_…'"
                    /></Field>
                    <Field
                        label="Webhook signing secret"
                        for="s-wh"
                        :error="stripe.errors.stripe_webhook_secret"
                        :hint="business.stripe_webhook_set ? 'Saved. Paste a new one to replace it.' : 'Starts with whsec_'"
                        ><input
                            id="s-wh"
                            v-model="stripe.stripe_webhook_secret"
                            type="password"
                            class="field num"
                            autocomplete="off"
                            :placeholder="business.stripe_webhook_set ? '••••••••••••' : 'whsec_…'"
                    /></Field>
                    <div class="flex flex-wrap justify-end gap-3 sm:col-span-2">
                        <button
                            v-if="business.stripe_key_set || business.stripe_webhook_set"
                            type="button"
                            class="btn-ghost text-destructive"
                            @click="disconnecting = true"
                        >
                            Turn off online payments
                        </button>
                        <button
                            type="submit"
                            class="btn-primary"
                            :disabled="stripe.processing || !(stripe.stripe_secret || stripe.stripe_webhook_secret)"
                        >
                            {{ stripe.processing ? 'Saving…' : 'Save keys' }}
                        </button>
                    </div>
                </form>
            </template>
        </section>

        <ConfirmDialog
            v-model:open="disconnecting"
            title="Turn off online payments?"
            description="The Pay now button disappears from invoices. Your keys are deleted; payments already received stay recorded."
            confirm-label="Turn off"
            @confirm="disconnect"
        />
    </AuthenticatedLayout>
</template>
