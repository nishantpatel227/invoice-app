<script setup lang="ts">
import {
    AlertDialogRoot,
    AlertDialogPortal,
    AlertDialogOverlay,
    AlertDialogContent,
    AlertDialogTitle,
    AlertDialogDescription,
    AlertDialogCancel,
} from 'reka-ui';

// Every destructive action goes through this: nothing is deleted on one click.
const open = defineModel('open', { type: Boolean, default: false });
defineProps({
    title: { type: String, required: true },
    description: String,
    confirmLabel: { type: String, default: 'Delete' },
    /** The way out, when "Cancel" would be confusing, as next to "Cancel Pro" */
    cancelLabel: { type: String, default: 'Cancel' },
    danger: { type: Boolean, default: true },
    busy: Boolean,
});
const emit = defineEmits(['confirm']);

// Tell the page first, then close. (reka-ui's AlertDialogAction closes on the same click, sometimes
// before the page's handler runs; pages that clear their "what to delete" state on close then sent nothing.)
function confirm() {
    emit('confirm');
    open.value = false;
}
</script>

<template>
    <AlertDialogRoot v-model:open="open">
        <AlertDialogPortal>
            <AlertDialogOverlay class="fixed inset-0 z-modal bg-backdrop data-[state=open]:animate-[fade-in_var(--dur-base)]" />
            <AlertDialogContent
                class="pop fixed top-1/2 left-1/2 z-modal w-[calc(100%-32px)] max-w-md -translate-x-1/2 -translate-y-1/2 rounded-xl bg-card p-6 text-foreground focus:outline-none"
                style="box-shadow: var(--shadow-lg)"
            >
                <AlertDialogTitle class="text-lg font-semibold">{{ title }}</AlertDialogTitle>
                <AlertDialogDescription v-if="description" class="mt-2 text-sm text-muted-foreground">{{ description }}</AlertDialogDescription>
                <slot />
                <div class="mt-6 flex justify-end gap-3">
                    <AlertDialogCancel class="btn-secondary">{{ cancelLabel }}</AlertDialogCancel>
                    <button type="button" :class="danger ? 'btn-danger' : 'btn-primary'" :disabled="busy" @click="confirm">{{ confirmLabel }}</button>
                </div>
            </AlertDialogContent>
        </AlertDialogPortal>
    </AlertDialogRoot>
</template>
