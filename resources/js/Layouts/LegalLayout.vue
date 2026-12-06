<script setup lang="ts">
// Privacy Policy and Terms of Service: plain reading page with the public header and footer
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppFooter from '@/Components/AppFooter.vue';
import InvoFlowLogo from '@/Components/InvoFlowLogo.vue';
import { dashboard, login, privacy, terms } from '@/routes';
import { formatDate } from '@/lib/dates';

defineProps<{ title: string; updated: string }>();
const user = usePage().props.auth?.user;
</script>

<template>
    <Head :title="title" />
    <div class="min-h-dvh bg-background">
        <header class="border-b border-border">
            <div class="mx-auto flex max-w-3xl items-center justify-between px-6 py-5">
                <Link href="/" class="text-foreground" aria-label="InvoFlow home"><InvoFlowLogo class="h-7 w-auto" /></Link>
                <nav class="flex items-center gap-1 text-sm">
                    <Link :href="privacy().url" class="rounded-lg px-3 py-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                        >Privacy</Link
                    >
                    <Link :href="terms().url" class="rounded-lg px-3 py-1.5 text-muted-foreground hover:bg-muted hover:text-foreground">Terms</Link>
                    <Link v-if="user" :href="dashboard().url" class="btn-secondary btn-sm ml-2">Dashboard</Link>
                    <Link v-else :href="login().url" class="btn-secondary btn-sm ml-2">Sign in</Link>
                </nav>
            </div>
        </header>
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
