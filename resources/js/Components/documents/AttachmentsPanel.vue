<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { LoaderCircle, Paperclip, Plus, X } from 'lucide-vue-next';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import { fileSize } from '@/lib/utils';
import { openUpgrade } from '@/lib/plan';
import { useCan, usePlanFeature } from '@/lib/can';
import attachmentsRoutes from '@/routes/attachments';
import type { InvoiceFile } from '@/types';

// Files that go out with the invoice: a photo, contract or timesheet.
const props = defineProps<{ invoiceId: number; files: InvoiceFile[] }>();

const can = useCan();
const allowed = usePlanFeature('attachments');
const input = ref<HTMLInputElement | null>(null);
const form = useForm<{ file: File | null }>({ file: null });
const add = () => (allowed.value ? input.value?.click() : openUpgrade('attachments'));
function upload(e: Event) {
    const el = e.target as HTMLInputElement;
    form.file = el.files?.[0] ?? null;
    if (!form.file) return;
    form.clearErrors();
    if (form.file.size > 10 * 1024 * 1024) form.setError('file', 'Files on an invoice can be 10 MB together.');
    else form.post(attachmentsRoutes.store(props.invoiceId).url, { preserveScroll: true, forceFormData: true });
    el.value = '';
}

const removing = ref<InvoiceFile | null>(null);
const removingOpen = computed({ get: () => !!removing.value, set: (v) => !v && (removing.value = null) });
function remove() {
    router.delete(attachmentsRoutes.destroy([props.invoiceId, removing.value!.id!]).url, {
        preserveScroll: true,
        onFinish: () => (removing.value = null),
    });
}
</script>

<template>
    <section class="panel rise" aria-labelledby="h-files">
        <div class="mb-3 flex items-center justify-between">
            <h2 id="h-files" class="flex items-center gap-2 font-semibold"><Paperclip class="h-4 w-4 text-muted-foreground" />Files</h2>
            <button v-if="can.edit && files.length < 5" type="button" class="btn-ghost btn-sm text-primary" :disabled="form.processing" @click="add">
                <LoaderCircle v-if="form.processing" class="ic animate-spin" /><Plus v-else class="ic" />{{
                    form.processing ? 'Adding…' : 'Add file'
                }}
            </button>
        </div>
        <input
            ref="input"
            type="file"
            class="hidden"
            aria-label="Add a file"
            data-test="add-file"
            accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.docx,.xlsx,.csv"
            @change="upload"
        />
        <ul v-if="files.length" class="text-sm">
            <li v-for="f in files" :key="f.id" class="flex items-center gap-3 py-2">
                <a :href="f.url" class="min-w-0 flex-1 truncate font-medium text-primary hover:underline">{{ f.name }}</a>
                <span class="shrink-0 text-xs text-muted-foreground">{{ fileSize(f.size) }}</span>
                <button
                    v-if="can.edit"
                    type="button"
                    class="btn-icon h-8 w-8 text-muted-foreground hover:text-destructive"
                    :aria-label="`Remove ${f.name}`"
                    @click="removing = f"
                >
                    <X class="ic" />
                </button>
            </li>
        </ul>
        <p v-else class="text-sm text-muted-foreground">Add a photo, contract or timesheet. Your client gets it with the invoice.</p>
        <p v-if="form.errors.file" class="err" role="alert">{{ form.errors.file }}</p>

        <ConfirmDialog
            v-model:open="removingOpen"
            title="Remove this file?"
            :description="removing ? `${removing.name} is deleted for good, and your client can’t download it any more.` : ''"
            confirm-label="Remove file"
            @confirm="remove"
        />
    </section>
</template>
