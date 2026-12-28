<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Plus, CircleUser, MapPin, SlidersHorizontal } from 'lucide-vue-next';
import Field from '@/Components/ui/Field.vue';
import SelectField from '@/Components/ui/SelectField.vue';

const props = defineProps({
    form: { type: Object, required: true },
    submitLabel: { type: String, default: 'Save' },
    cancelHref: String,
});
const emit = defineEmits(['submit']);

const ADDRESS = ['address_line1', 'address_line2', 'city', 'state', 'postal_code', 'country'];
const sameAsBilling = ref(ADDRESS.every((k) => (props.form[`shipping_${k}`] || '') === (props.form[`billing_${k}`] || '')));
watch(
    [sameAsBilling, () => ADDRESS.map((k) => props.form[`billing_${k}`])],
    () => {
        if (sameAsBilling.value) ADDRESS.forEach((k) => (props.form[`shipping_${k}`] = props.form[`billing_${k}`]));
    },
    { immediate: true },
);

// The optional boxes stay behind a button on phones until they're wanted, filled in or wrong
const OPTIONAL = ['company_name', 'contact_person', 'phone_business', 'phone_personal', 'phone_extension', 'tax_number'];
const more = ref(OPTIONAL.some((k) => props.form[k]));
const folded = computed(() => !more.value && !OPTIONAL.some((k) => props.form.errors[k]));

const currencies = ['CAD', 'USD', 'EUR', 'GBP', 'AUD', 'INR'];
</script>

<template>
    <form class="grid gap-stack" novalidate @submit.prevent="emit('submit')">
        <section class="headrow panel rise" style="--i: 1">
            <h2 class="ct mb-4"><CircleUser aria-hidden="true" />Client</h2>
            <div class="headrow-end seg mb-4 w-max" role="radiogroup" aria-label="Client type">
                <button
                    v-for="t in [
                        ['individual', 'Person'],
                        ['business', 'Business'],
                    ]"
                    :key="t[0]"
                    type="button"
                    role="radio"
                    :aria-checked="form.type === t[0]"
                    :class="{ on: form.type === t[0] }"
                    @click="form.type = t[0]"
                >
                    {{ t[1] }}
                </button>
            </div>
            <div class="f12 grid gap-4 sm:grid-cols-2">
                <Field label="Name" for="c-name" class="c3" :error="form.errors.name"
                    ><input id="c-name" v-model="form.name" class="field" :class="form.errors.name && 'field-err'" required autofocus
                /></Field>
                <Field
                    v-if="form.type === 'business'"
                    label="Company name"
                    for="c-company"
                    class="c3"
                    optional
                    :class="folded && 'max-sm:hidden'"
                    :error="form.errors.company_name"
                    ><input id="c-company" v-model="form.company_name" class="field"
                /></Field>
                <Field
                    v-if="form.type === 'business'"
                    label="Contact person"
                    for="c-contact"
                    class="c3"
                    optional
                    :class="folded && 'max-sm:hidden'"
                    :error="form.errors.contact_person"
                    ><input id="c-contact" v-model="form.contact_person" class="field"
                /></Field>
                <Field label="Email" for="c-email" class="c3" hint="Invoices are sent here." :error="form.errors.email"
                    ><input id="c-email" v-model="form.email" type="email" class="field" :class="form.errors.email && 'field-err'"
                /></Field>
                <Field
                    label="Phone"
                    for="c-phone"
                    class="c4"
                    optional
                    :class="folded && 'max-sm:hidden'"
                    :error="form.errors.phone_business || form.errors.phone_personal || form.errors.phone_extension"
                >
                    <div class="flex gap-2">
                        <input v-if="form.type === 'business'" id="c-phone" v-model="form.phone_business" type="tel" class="field" />
                        <input v-else id="c-phone" v-model="form.phone_personal" type="tel" class="field" />
                        <input
                            v-if="form.type === 'business'"
                            v-model="form.phone_extension"
                            class="field w-24"
                            placeholder="Ext."
                            aria-label="Extension"
                        />
                    </div>
                </Field>
                <Field label="Currency" for="c-cur" class="c4" hint="Invoices for this client use it." :error="form.errors.currency">
                    <SelectField id="c-cur" v-model="form.currency"
                        ><option value="">CAD (default)</option>
                        <option v-for="c in currencies" :key="c" :value="c">{{ c }}</option></SelectField
                    >
                </Field>
                <Field label="Tax number" for="c-tax" class="c4" optional :class="folded && 'max-sm:hidden'" :error="form.errors.tax_number"
                    ><input id="c-tax" v-model="form.tax_number" class="field" placeholder="e.g. GST/HST number"
                /></Field>
                <button v-if="folded" type="button" class="btn-ghost w-max px-2 text-primary sm:hidden" data-test="client-more" @click="more = true">
                    <Plus class="ic" />Phone, tax number{{ form.type === 'business' ? ', company' : '' }}
                </button>
            </div>
        </section>

        <section class="panel rise" style="--i: 2">
            <h2 class="ct mb-4"><MapPin aria-hidden="true" />Billing address</h2>
            <div class="f12 grid gap-4 sm:grid-cols-2">
                <Field label="Address" for="b-1" :error="form.errors.billing_address_line1" class="c8 sm:col-span-2"
                    ><input id="b-1" v-model="form.billing_address_line1" class="field" autocomplete="address-line1"
                /></Field>
                <Field label="Address line 2" for="b-2" :error="form.errors.billing_address_line2" optional class="c4 sm:col-span-2"
                    ><input id="b-2" v-model="form.billing_address_line2" class="field" autocomplete="address-line2"
                /></Field>
                <Field label="City" for="b-city" class="c3" :error="form.errors.billing_city"
                    ><input id="b-city" v-model="form.billing_city" class="field"
                /></Field>
                <Field label="Province or state" for="b-state" class="c3" :error="form.errors.billing_state"
                    ><input id="b-state" v-model="form.billing_state" class="field"
                /></Field>
                <Field label="Postal code" for="b-zip" class="c3" :error="form.errors.billing_postal_code"
                    ><input id="b-zip" v-model="form.billing_postal_code" class="field"
                /></Field>
                <Field label="Country" for="b-country" class="c3" :error="form.errors.billing_country"
                    ><input id="b-country" v-model="form.billing_country" class="field"
                /></Field>
            </div>
            <label class="mt-6 flex items-center gap-3 text-sm"
                ><input v-model="sameAsBilling" type="checkbox" class="check" />Shipping address is the same</label
            >
            <div v-if="!sameAsBilling" class="f12 mt-4 grid gap-4 sm:grid-cols-2">
                <h3 class="font-medium sm:col-span-2">Shipping address</h3>
                <Field label="Address" for="s-1" :error="form.errors.shipping_address_line1" class="c8 sm:col-span-2"
                    ><input id="s-1" v-model="form.shipping_address_line1" class="field"
                /></Field>
                <Field label="Address line 2" for="s-2" :error="form.errors.shipping_address_line2" optional class="c4 sm:col-span-2"
                    ><input id="s-2" v-model="form.shipping_address_line2" class="field"
                /></Field>
                <Field label="City" for="s-city" class="c3" :error="form.errors.shipping_city"
                    ><input id="s-city" v-model="form.shipping_city" class="field"
                /></Field>
                <Field label="Province or state" for="s-state" class="c3" :error="form.errors.shipping_state"
                    ><input id="s-state" v-model="form.shipping_state" class="field"
                /></Field>
                <Field label="Postal code" for="s-zip" class="c3" :error="form.errors.shipping_postal_code"
                    ><input id="s-zip" v-model="form.shipping_postal_code" class="field"
                /></Field>
                <Field label="Country" for="s-country" class="c3" :error="form.errors.shipping_country"
                    ><input id="s-country" v-model="form.shipping_country" class="field"
                /></Field>
            </div>
        </section>

        <section class="side8 panel rise" style="--i: 3">
            <h2 class="ct mb-4"><SlidersHorizontal aria-hidden="true" />More</h2>
            <Field label="Private notes" for="c-notes" hint="Only you see these." :error="form.errors.notes">
                <textarea id="c-notes" v-model="form.notes" rows="3" class="field"></textarea>
            </Field>
            <div class="mt-4 grid gap-3">
                <label class="flex items-center justify-between gap-4 text-sm"
                    ><span>Email invoices to this client</span
                    ><button
                        type="button"
                        role="switch"
                        class="sw"
                        :aria-checked="!!form.receive_email"
                        @click="form.receive_email = !form.receive_email"
                    >
                        <span class="sr-only">Email invoices</span>
                    </button></label
                >
                <label class="flex items-center justify-between gap-4 text-sm"
                    ><span>Active client</span
                    ><button type="button" role="switch" class="sw" :aria-checked="!!form.is_active" @click="form.is_active = !form.is_active">
                        <span class="sr-only">Active</span>
                    </button></label
                >
            </div>
        </section>

        <div class="flex justify-end gap-3">
            <Link v-if="cancelHref" :href="cancelHref" class="btn-secondary">Cancel</Link>
            <button type="submit" class="btn-primary" :disabled="form.processing">{{ submitLabel }}</button>
        </div>
    </form>
</template>
