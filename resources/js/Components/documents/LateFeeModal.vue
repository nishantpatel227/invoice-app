<script setup lang="ts">
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/ui/Modal.vue';
import Field from '@/Components/ui/Field.vue';
import { formatMoney } from '@/lib/money';
import lateFeeRoutes from '@/routes/late-fee';
import type { Invoice } from '@/types';

const open = defineModel('open', { type: Boolean, default: false });
const props = defineProps<{ invoice: Pick<Invoice, 'id' | 'invoice_number' | 'balance' | 'currency'>; suggested: number }>();

const form = useForm<{ amount: number | string }>({ amount: '' });
watch(open, (isOpen) => {
    if (!isOpen) return;
    form.amount = props.suggested || '';
    form.clearErrors();
});
const save = () => form.post(lateFeeRoutes.store(props.invoice.id).url, { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <Modal
        v-model:open="open"
        title="Add a late fee"
        :description="`${formatMoney(invoice.balance, invoice.currency)} is overdue on ${invoice.invoice_number}.`"
    >
        <form class="grid gap-4" @submit.prevent="save">
            <Field
                label="Fee"
                for="lf-amount"
                :error="form.errors.amount"
                hint="Added to the total with no tax. Only charge one your client agreed to."
            >
                <input id="lf-amount" v-model="form.amount" inputmode="decimal" class="field num" placeholder="0.00" required />
            </Field>
            <div class="flex justify-end gap-3">
                <button type="button" class="btn-secondary" @click="open = false">Cancel</button>
                <button type="submit" class="btn-primary" :disabled="form.processing">Add late fee</button>
            </div>
        </form>
    </Modal>
</template>
