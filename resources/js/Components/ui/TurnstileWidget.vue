<script setup lang="ts">
// Cloudflare Turnstile: the bot check on sign-up. Most people never see a challenge; the token goes in with the form.
import { onBeforeUnmount, onMounted, ref } from 'vue';

type Turnstile = {
    render: (el: HTMLElement, options: Record<string, unknown>) => string;
    reset: (id?: string) => void;
    remove: (id?: string) => void;
};
declare global {
    interface Window {
        turnstile?: Turnstile;
    }
}

const props = defineProps<{ siteKey: string }>();
const token = defineModel<string>({ default: '' });

const el = ref<HTMLElement | null>(null);
const failed = ref(false);
let widgetId: string | undefined;

const SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
let loading: Promise<void> | null = null;
function loadScript(): Promise<void> {
    if (window.turnstile) return Promise.resolve();
    loading ??= new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = SCRIPT;
        s.async = true;
        s.onload = () => resolve();
        s.onerror = () => {
            loading = null;
            reject(new Error('Turnstile failed to load'));
        };
        document.head.appendChild(s);
    });
    return loading;
}

onMounted(async () => {
    try {
        await loadScript();
    } catch {
        failed.value = true;
        return;
    }
    if (!el.value || !window.turnstile) return;
    widgetId = window.turnstile.render(el.value, {
        sitekey: props.siteKey,
        size: 'flexible',
        appearance: 'interaction-only',
        callback: (t: string) => (token.value = t),
        'expired-callback': () => (token.value = ''),
        'error-callback': () => {
            token.value = '';
        },
    });
});

onBeforeUnmount(() => {
    if (widgetId !== undefined) window.turnstile?.remove(widgetId);
});

/** Tokens work once: call after a failed submit to get a fresh one. */
function reset() {
    token.value = '';
    if (widgetId !== undefined) window.turnstile?.reset(widgetId);
}
defineExpose({ reset });
</script>

<template>
    <div>
        <div ref="el" />
        <p v-if="failed" class="err" role="alert">The bot check didn’t load. Check your connection or turn off content blockers, then reload.</p>
    </div>
</template>
