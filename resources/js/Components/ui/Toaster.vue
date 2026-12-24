<script setup lang="ts">
import { Check, CircleAlert, Info, X } from 'lucide-vue-next';
import { toasts, dismiss } from '@/lib/toast';

const icons = { success: Check, error: CircleAlert, info: Info };
const tones = {
    success: 'bg-(--paid-bg) text-(--paid-fg)',
    error: 'bg-(--overdue-bg) text-(--overdue-fg)',
    info: 'bg-primary-soft text-primary-soft-foreground',
};
</script>

<template>
    <div
        class="pointer-events-none fixed inset-x-4 bottom-24 z-[60] flex flex-col items-center gap-2 md:inset-x-auto md:right-6 md:bottom-6 md:items-end"
        aria-live="polite"
        role="status"
    >
        <TransitionGroup
            enter-from-class="opacity-0 translate-y-3"
            leave-to-class="opacity-0 translate-y-3"
            enter-active-class="transition duration-300 ease-[cubic-bezier(.22,1,.36,1)]"
            leave-active-class="transition duration-200"
        >
            <div
                v-for="t in toasts"
                :key="t.id"
                class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-xl border border-border bg-card p-4 text-sm"
                style="box-shadow: var(--shadow-lg)"
            >
                <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full" :class="tones[t.type]"
                    ><component :is="icons[t.type]" class="ic" :class="t.type === 'success' && 'draw'"
                /></span>
                <div class="min-w-0 flex-1 pt-0.5">
                    <p class="font-medium">{{ t.message }}</p>
                    <p v-if="t.description" class="mt-0.5 text-muted-foreground">{{ t.description }}</p>
                </div>
                <button
                    v-if="t.action"
                    type="button"
                    class="shrink-0 pt-0.5 font-semibold text-primary hover:underline"
                    @click="
                        t.action.run();
                        dismiss(t.id);
                    "
                >
                    {{ t.action.label }}
                </button>
                <button
                    type="button"
                    class="shrink-0 rounded p-0.5 text-muted-foreground hover:text-foreground"
                    aria-label="Dismiss"
                    @click="dismiss(t.id)"
                >
                    <X class="ic" />
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>
