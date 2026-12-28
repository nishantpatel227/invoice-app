<script setup lang="ts">
// 403, 404, 419, 429, 500 and 503 in the app's style (bootstrap/app.php)
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, RotateCw } from 'lucide-vue-next';
import PublicFooter from '@/Components/PublicFooter.vue';
import PublicHeader from '@/Components/PublicHeader.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps<{ status: number; reference?: string | null }>();

const copy: Record<number, { title: string; text: string }> = {
    403: { title: 'You can’t open this', text: 'Your role on this team doesn’t allow it. Ask the team owner if you need access.' },
    404: { title: 'Page not found', text: 'The link may be old, or the page was moved or deleted.' },
    419: { title: 'This page expired', text: 'It was open for a long time, so we couldn’t save that safely. Reload the page and try again.' },
    429: { title: 'Too many tries', text: 'Please wait a minute, then try again.' },
    500: { title: 'Something went wrong', text: 'It’s on our side, not yours. We’ve been told about it. Try again in a moment.' },
    503: { title: 'Back in a few minutes', text: 'InvoLeaf is being updated. Your invoices are safe. Please try again shortly.' },
};

const message = computed(() => copy[props.status] ?? copy[500]);
const canGoBack = computed(() => props.status !== 503);
const reload = () => window.location.reload();
const back = () => (window.history.length > 1 ? window.history.back() : window.location.assign('/'));
</script>

<template>
    <Head :title="message.title" />
    <PublicLayout>
        <PublicHeader />
        <main class="hero-ink relative mx-auto flex min-h-[62dvh] max-w-7xl flex-col justify-center px-4 pt-16 sm:px-8">
            <p class="text-lg font-semibold">Error {{ status }}</p>
            <h1 class="home-title mt-3">{{ message.title }}</h1>
            <p class="mt-6 max-w-lg text-lg text-pretty sm:text-xl">{{ message.text }}</p>
            <!-- Matches the line in the log and the alert email (#160) -->
            <p v-if="reference" class="mt-3 text-muted-foreground" data-test="error-reference">
                If you contact us, mention reference <strong class="font-mono font-semibold text-foreground select-all">{{ reference }}</strong>.
            </p>
            <div class="mt-10 flex flex-wrap gap-3">
                <button v-if="status === 419 || status >= 500" type="button" class="btn-duo" @click="reload"><RotateCw class="ic" />Try again</button>
                <button v-if="canGoBack" type="button" class="btn-duo" :class="(status === 419 || status >= 500) && 'quiet'" @click="back">
                    <ArrowLeft class="ic" />Go back
                </button>
                <Link v-if="canGoBack" href="/" class="btn-duo quiet">Home</Link>
            </div>
        </main>
        <PublicFooter />
    </PublicLayout>
</template>
