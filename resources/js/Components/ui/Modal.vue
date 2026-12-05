<script setup lang="ts">
import { DialogRoot, DialogPortal, DialogOverlay, DialogContent, DialogTitle, DialogDescription, DialogClose } from 'reka-ui';
import { X } from 'lucide-vue-next';

const open = defineModel('open', { type: Boolean, default: false });
defineProps({
    title: String,
    description: String,
    size: { type: String, default: 'max-w-lg' },
});
</script>

<template>
    <DialogRoot v-model:open="open">
        <DialogPortal>
            <DialogOverlay class="fixed inset-0 z-50 bg-black/50 data-[state=open]:animate-[fade-in_.2s]" />
            <DialogContent
                class="fixed top-1/2 left-1/2 z-50 grid max-h-[calc(100dvh-32px)] w-[calc(100%-32px)] -translate-x-1/2 -translate-y-1/2 gap-4 overflow-y-auto rounded-2xl border border-border bg-card p-6 text-foreground focus:outline-none"
                :class="size"
                style="box-shadow: var(--shadow-lg)"
            >
                <div class="pop">
                    <div class="mb-4 pr-8">
                        <DialogTitle class="text-lg font-semibold">{{ title }}</DialogTitle>
                        <DialogDescription v-if="description" class="mt-1 text-sm text-muted-foreground">{{ description }}</DialogDescription>
                    </div>
                    <slot />
                </div>
                <DialogClose class="btn-icon absolute top-4 right-4" aria-label="Close"><X class="ic" /></DialogClose>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
