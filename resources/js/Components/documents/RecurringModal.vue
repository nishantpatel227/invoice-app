<script setup>
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/ui/Modal.vue';
import Field from '@/Components/ui/Field.vue';
import SelectField from '@/Components/ui/SelectField.vue';
import { addDays, toISODate, today } from '@/lib/dates';

// Repeat an invoice on a schedule, or change an existing schedule.
const open = defineModel('open', { type: Boolean, default: false });
const props = defineProps({
    frequencies: { type: Object, required: true },
    invoice: { type: Object, default: null }, // making one from an invoice
    profile: { type: Object, default: null }, // changing one
});

const form = useForm({ name: '', frequency: 'month', next_run_on: '', ends_on: '', auto_send: false });
watch(open, (isOpen) => {
    if (!isOpen) return;
    const p = props.profile;
    form.defaults({
        name: p?.name ?? '',
        frequency: p?.frequency ?? 'month',
        next_run_on: p?.next_run_on ?? toISODate(addDays(today(), 30)),
        ends_on: p?.ends_on ?? '',
        auto_send: p?.auto_send ?? false,
    });
    form.reset();
    form.clearErrors();
});

function save() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    form.transform((d) => ({ ...d, ends_on: d.ends_on || null }));
    props.profile ? form.put(route('recurring.update', props.profile.id), opts) : form.post(route('recurring.store', props.invoice.id), opts);
}
</script>

<template>
    <Modal v-model:open="open" :title="profile ? 'Change schedule' : 'Make it recurring'" :description="profile ? 'Changes apply to the next invoices it makes.' : `A copy of ${invoice?.invoice_number} is made on each date, with fresh dates and the next number.`">
        <form class="grid gap-4" @submit.prevent="save">
            <Field label="Name" for="rc-name" hint="Optional, e.g. Monthly retainer" :error="form.errors.name"><input id="rc-name" v-model="form.name" class="field" /></Field>
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="Repeat" for="rc-freq" :error="form.errors.frequency">
                    <SelectField id="rc-freq" v-model="form.frequency"><option v-for="(label, k) in frequencies" :key="k" :value="k">{{ label }}</option></SelectField>
                </Field>
                <Field :label="profile ? 'Next invoice on' : 'First invoice on'" for="rc-next" :error="form.errors.next_run_on"><input id="rc-next" v-model="form.next_run_on" type="date" class="field" :min="today()" required /></Field>
            </div>
            <Field label="Stop after" for="rc-end" hint="Optional. Leave empty to keep going." :error="form.errors.ends_on"><input id="rc-end" v-model="form.ends_on" type="date" class="field" /></Field>
            <label class="flex items-start gap-2 text-sm">
                <input v-model="form.auto_send" type="checkbox" class="check mt-0.5" />
                <span><span class="font-medium">Email it to the client automatically</span><span class="block text-muted-foreground">Otherwise each one waits as a draft for you to check and send.</span></span>
            </label>
            <div class="flex justify-end gap-3">
                <button type="button" class="btn-secondary" @click="open = false">Cancel</button>
                <button type="submit" class="btn-primary" :disabled="form.processing">{{ profile ? 'Save' : 'Start schedule' }}</button>
            </div>
        </form>
    </Modal>
</template>
