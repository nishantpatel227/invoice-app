<script setup lang="ts">
import { ref } from 'vue';
import { Check, Copy, ExternalLink } from 'lucide-vue-next';

withDefaults(defineProps<{ url: string; label?: string }>(), { label: 'Client link' });
const copied = ref(false);
async function copy(url: string) {
    await navigator.clipboard?.writeText(url);
    copied.value = true;
    setTimeout(() => (copied.value = false), 1800);
}
</script>

<template>
    <div>
        <div class="mb-1.5 text-xs text-muted-foreground">{{ label }}</div>
        <div class="flex items-center gap-1.5">
            <input
                :value="url"
                readonly
                class="field h-9 min-w-0 flex-1 text-xs text-muted-foreground"
                :aria-label="label"
                @focus="($event.target as HTMLInputElement).select()"
            />
            <button type="button" class="btn-icon h-9 w-9 border border-border" :aria-label="copied ? 'Copied' : 'Copy link'" @click="copy(url)">
                <Check v-if="copied" class="ic text-(--paid-fg)" /><Copy v-else class="ic" />
            </button>
            <a :href="url" target="_blank" rel="noopener" class="btn-icon h-9 w-9 border border-border" aria-label="Open as your client sees it"
                ><ExternalLink class="ic"
            /></a>
        </div>
    </div>
</template>
