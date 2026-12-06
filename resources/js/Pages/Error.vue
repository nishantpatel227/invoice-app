<script setup lang="ts">
// 403, 404, 419, 429, 500 and 503 in the app's style (bootstrap/app.php)
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, RotateCw } from 'lucide-vue-next';
import AppFooter from '@/Components/AppFooter.vue';
import InvoFlowLogo from '@/Components/InvoFlowLogo.vue';

const props = defineProps<{ status: number }>();

const copy: Record<number, { title: string; text: string }> = {
    403: { title: 'You can’t open this', text: 'Your role on this team doesn’t allow it. Ask the team owner if you need access.' },
    404: { title: 'Page not found', text: 'The link may be old, or the page was moved or deleted.' },
    419: { title: 'This page expired', text: 'It was open for a long time, so we couldn’t save that safely. Reload the page and try again.' },
    429: { title: 'Too many tries', text: 'Please wait a minute, then try again.' },
    500: { title: 'Something went wrong', text: 'It’s on our side, not yours. We’ve been told about it. Try again in a moment.' },
    503: { title: 'Back in a few minutes', text: 'InvoFlow is being updated. Your invoices are safe. Please try again shortly.' },
};

const message = computed(() => copy[props.status] ?? copy[500]);
const canGoBack = computed(() => props.status !== 503);
const reload = () => window.location.reload();
const back = () => (window.history.length > 1 ? window.history.back() : window.location.assign('/'));
</script>

<template>
    <Head :title="message.title" />
    <div class="flex min-h-dvh flex-col bg-background px-6 py-8">
        <Link href="/" class="w-max text-foreground" aria-label="InvoFlow home"><InvoFlowLogo class="h-7 w-auto" /></Link>
        <main class="mx-auto my-auto w-full max-w-md py-16 text-center">
            <p class="text-sm font-semibold text-primary">Error {{ status }}</p>
            <h1 class="mt-3 text-3xl font-semibold tracking-tight">{{ message.title }}</h1>
            <p class="mt-3 text-muted-foreground">{{ message.text }}</p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <button v-if="status === 419 || status >= 500" type="button" class="btn-primary" @click="reload">
                    <RotateCw class="ic" />Try again
                </button>
                <button v-if="canGoBack" type="button" :class="status === 419 || status >= 500 ? 'btn-secondary' : 'btn-primary'" @click="back">
                    <ArrowLeft class="ic" />Go back
                </button>
                <Link v-if="canGoBack" href="/" class="btn-secondary">Home</Link>
            </div>
        </main>
        <AppFooter center />
    </div>
</template>
