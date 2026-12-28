<script setup lang="ts">
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Paperclip, Send } from 'lucide-vue-next';
import Modal from '@/Components/ui/Modal.vue';
import Field from '@/Components/ui/Field.vue';
import type { EmailDefaults } from '@/types';

// Email an invoice or estimate (or a reminder) with its private link and, if wanted, the PDF.
const open = defineModel('open', { type: Boolean, default: false });
const props = withDefaults(
    defineProps<{
        url: string; // route to POST to
        defaults: EmailDefaults;
        reminder?: boolean;
        label?: string;
        /** Files on the invoice that go out with it (not with a reminder) */
        files?: number;
    }>(),
    { reminder: false, label: 'invoice', files: 0 },
);

const form = useForm({ to: '', cc: '', subject: '', message: '', attach_pdf: true, reminder: false });
watch(
    open,
    (isOpen) => {
        if (!isOpen) return;
        form.defaults({
            to: props.defaults.to ?? '',
            cc: '',
            subject: props.reminder ? props.defaults.reminder_subject : props.defaults.subject,
            message: props.reminder ? props.defaults.reminder_message : props.defaults.message,
            attach_pdf: true,
            reminder: props.reminder,
        });
        form.reset();
        form.clearErrors();
    },
    { immediate: true },
);

const send = () => form.post(props.url, { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <Modal
        v-model:open="open"
        :title="reminder ? 'Send a reminder' : `Email this ${label}`"
        :description="
            reminder ? 'A friendly nudge, with a link to view and pay.' : 'Your client gets a link to view it online, and the PDF if you like.'
        "
        size="max-w-xl"
    >
        <form class="grid gap-4 [&_:is(input,textarea)]:scroll-mb-24" @submit.prevent="send">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="To" for="sd-to" :error="form.errors.to"
                    ><input id="sd-to" v-model="form.to" type="email" class="field" required autocomplete="off"
                /></Field>
                <Field label="Cc" for="sd-cc" :error="form.errors.cc" optional
                    ><input id="sd-cc" v-model="form.cc" type="email" class="field" autocomplete="off"
                /></Field>
            </div>
            <Field label="Subject" for="sd-subject" :error="form.errors.subject"
                ><input id="sd-subject" v-model="form.subject" class="field" required
            /></Field>
            <Field label="Message" for="sd-msg" :error="form.errors.message">
                <textarea id="sd-msg" v-model="form.message" rows="7" class="field" required></textarea>
            </Field>
            <label class="flex items-center gap-2 text-sm"
                ><input v-model="form.attach_pdf" type="checkbox" class="check" /><Paperclip class="ic text-muted-foreground" />Attach the PDF</label
            >
            <p v-if="files && !reminder" class="text-sm text-muted-foreground">
                {{ files === 1 ? 'The file on this invoice goes' : `The ${files} files on this invoice go` }} with it.
            </p>
            <!-- Stays at the bottom of the window while the email scrolls behind it, so Send is always in reach on phones -->
            <div class="sticky -bottom-6 z-sticky -mx-6 -mb-6 flex justify-end gap-3 rounded-b-xl bg-card px-6 pt-3 pb-6">
                <button type="button" class="btn-secondary" @click="open = false">Cancel</button>
                <button type="submit" class="btn-primary" :disabled="form.processing">
                    <Send class="ic" />{{ reminder ? 'Send reminder' : 'Send' }}
                </button>
            </div>
        </form>
    </Modal>
</template>
