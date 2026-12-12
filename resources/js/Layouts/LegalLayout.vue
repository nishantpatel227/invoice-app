<script setup lang="ts">
// Privacy Policy and Terms of Service: plain reading page with the public header and footer
import { Head } from '@inertiajs/vue3';
import AppFooter from '@/Components/AppFooter.vue';
import PublicHeader from '@/Components/PublicHeader.vue';
import { formatDate } from '@/lib/dates';

defineProps<{ title: string; updated: string }>();
</script>

<template>
    <Head :title="title" />
    <div class="min-h-dvh bg-background">
        <PublicHeader />
        <main class="mx-auto max-w-3xl px-6 py-12">
            <h1 class="text-3xl font-semibold tracking-tight">{{ title }}</h1>
            <p class="mt-2 text-sm text-muted-foreground">Last updated {{ formatDate(updated) }}</p>
            <article
                class="mt-8 leading-relaxed text-foreground/90 [&_a]:text-primary [&_a]:underline-offset-2 hover:[&_a]:underline [&_h2]:mt-10 [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:text-foreground [&_h3]:mt-6 [&_h3]:font-semibold [&_h3]:text-foreground [&_li]:mt-1.5 [&_p]:mt-3 [&_ul]:mt-3 [&_ul]:list-disc [&_ul]:pl-5"
            >
                <slot />
            </article>
        </main>
        <AppFooter class="mx-auto max-w-3xl border-t border-border px-6 py-8" />
    </div>
</template>
