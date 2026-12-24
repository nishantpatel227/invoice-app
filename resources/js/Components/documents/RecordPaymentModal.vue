<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/ui/Modal.vue';
import Field from '@/Components/ui/Field.vue';
import SelectField from '@/Components/ui/SelectField.vue';
import { formatMoney } from '@/lib/money';
import { today } from '@/lib/dates';
import paymentsRoutes from '@/routes/payments';
import type { Invoice } from '@/types';

// Money received: part or all of what's owed.
const open = defineModel('open', { type: Boolean, default: false });
const props = defineProps<{
    invoice: Pick<Invoice, 'id' | 'invoice_number' | 'balance' | 'deposit_due' | 'currency'>;
    methods: Record<string, string>;
}>();

const form = useForm<{ amount: number | string; paid_at: string; method: string; reference: string; notes: string }>({
    amount: '',
    paid_at: today(),
    method: 'etransfer',
    reference: '',
    notes: '',
});
watch(open, (isOpen) => {
    if (!isOpen) return;
    form.defaults({ amount: props.invoice.deposit_due || props.invoice.balance, paid_at: today(), method: 'etransfer', reference: '', notes: '' });
    form.reset();
    form.clearErrors();
});

const left = computed(() => Math.max(0, Math.round((props.invoice.balance - (Number(form.amount) || 0)) * 100) / 100));
const save = () => form.post(paymentsRoutes.store(props.invoice.id).url, { preserveScroll: true, onSuccess: () => (open.value = false) });
const manualMethods = computed(() => Object.entries(props.methods).filter(([k]) => k !== 'stripe'));
</script>

<template>
    <Modal
        v-model:open="open"
        title="Record a payment"
        :description="`${formatMoney(invoice.balance, invoice.currency)} still owed on ${invoice.invoice_number}.`"
    >
        <form class="grid gap-4" @submit.prevent="save">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="Amount" for="rp-amount" :error="form.errors.amount">
                    <input id="rp-amount" v-model="form.amount" inputmode="decimal" class="field num" required />
                </Field>
                <Field label="Date received" for="rp-date" :error="form.errors.paid_at"
                    ><input id="rp-date" v-model="form.paid_at" type="date" class="field" :max="today()" required
                /></Field>
            </div>
            <Field label="How they paid" for="rp-method" :error="form.errors.method">
                <SelectField id="rp-method" v-model="form.method"
                    ><option v-for="[k, label] in manualMethods" :key="k" :value="k">{{ label }}</option></SelectField
                >
            </Field>
            <Field label="Reference" for="rp-ref" hint="Optional: cheque number, e-Transfer reference…" :error="form.errors.reference"
                ><input id="rp-ref" v-model="form.reference" class="field"
            /></Field>
            <Field label="Note" for="rp-notes" hint="Optional, only your team sees it" :error="form.errors.notes">
                <textarea id="rp-notes" v-model="form.notes" rows="2" class="field"></textarea>
            </Field>
            <p class="text-sm text-muted-foreground">
                {{ left > 0 ? `${formatMoney(left, invoice.currency)} will still be owed after this.` : 'This pays the invoice in full.' }}
            </p>
            <div class="flex justify-end gap-3">
                <button type="button" class="btn-secondary" @click="open = false">Cancel</button>
                <button type="submit" class="btn-primary" :disabled="form.processing">Record payment</button>
            </div>
        </form>
    </Modal>
</template>
