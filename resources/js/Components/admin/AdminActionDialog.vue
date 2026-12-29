<script setup lang="ts">
// Every change in the admin area goes through this: what will happen, why, and the password when it's been a while.
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Field from '@/Components/ui/Field.vue';
import Modal from '@/Components/ui/Modal.vue';
import SelectField from '@/Components/ui/SelectField.vue';
import { confirmPassword } from '@/lib/confirmPassword';
import { today } from '@/lib/dates';
import type { AdminActionSpec } from '@/lib/admin';

const action = defineModel<AdminActionSpec | null>({ default: null });
const open = computed({ get: () => !!action.value, set: (v) => !v && (action.value = null) });
const form = useForm({ name: '', email: '', role: '', until: '', typed: '', reason: '' });

watch(action, (a) => {
    if (!a) return;
    form.reset();
    form.clearErrors();
    a.fields?.forEach((f) => (form[f.name] = f.value ?? ''));
});

async function submit() {
    const a = action.value;
    if (!a) return;
    try {
        await confirmPassword();
    } catch {
        return; // changed their mind
    }
    const sent = [...(a.fields ?? []).map((f) => f.name), ...(a.reason ? ['reason' as const] : [])];
    form.transform((data) => Object.fromEntries(sent.map((k) => [k, data[k]])) as unknown as typeof data).submit(a.method, a.url, {
        preserveScroll: true,
        onSuccess: () => (action.value = null),
    });
}
</script>

<template>
    <Modal v-model:open="open" :title="action?.title" :description="action?.description" size="max-w-md">
        <form v-if="action" class="grid gap-4" @submit.prevent="submit">
            <Field
                v-for="f in action.fields"
                :key="f.name"
                :label="f.label"
                :for="`a-${f.name}`"
                :hint="f.hint"
                :optional="f.optional"
                :error="form.errors[f.name]"
            >
                <SelectField v-if="f.type === 'role'" :id="`a-${f.name}`" v-model="form[f.name]">
                    <option value="accountant">Accountant</option>
                    <option value="viewer">Viewer</option>
                </SelectField>
                <input
                    v-else
                    :id="`a-${f.name}`"
                    v-model="form[f.name]"
                    :type="f.type"
                    class="field"
                    :class="form.errors[f.name] && 'field-err'"
                    :min="f.type === 'date' ? today() : undefined"
                    autocomplete="off"
                    :required="!f.optional"
                />
            </Field>
            <Field v-if="action.reason" label="Why?" for="a-reason" hint="Only you see this, in Changes." :error="form.errors.reason">
                <input
                    id="a-reason"
                    v-model="form.reason"
                    type="text"
                    class="field"
                    :class="form.errors.reason && 'field-err'"
                    maxlength="500"
                    autocomplete="off"
                    required
                />
            </Field>
            <div class="mt-2 flex justify-end gap-3">
                <button type="button" class="btn-secondary" @click="open = false">Go back</button>
                <button type="submit" :class="action.danger ? 'btn-danger' : 'btn-primary'" :disabled="form.processing">{{ action.confirm }}</button>
            </div>
        </form>
    </Modal>
</template>
