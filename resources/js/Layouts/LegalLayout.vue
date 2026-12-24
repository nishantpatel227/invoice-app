<script setup lang="ts">
// Privacy Policy and Terms of Service: a reading page with the public header and footer
import PublicFooter from '@/Components/PublicFooter.vue';
import PublicHeader from '@/Components/PublicHeader.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { formatDate } from '@/lib/dates';
import { Head } from '@inertiajs/vue3';

defineProps<{ title: string; updated: string }>();
</script>

<template>
    <Head :title="title" />
    <PublicLayout>
        <PublicHeader />
        <main class="relative mx-auto max-w-4xl px-4 pt-10 sm:px-8 sm:pt-20">
            <h1 class="hero-ink home-title page-title px-1">{{ title }}</h1>
            <p class="hero-ink mt-5 px-1 text-lg">Last updated {{ formatDate(updated) }}</p>
            <article class="sheet mt-10 sm:mt-14"><slot /></article>
        </main>
        <PublicFooter />
    </PublicLayout>
</template>

<style scoped>
article {
    font-size: 17px;
    line-height: 1.7;
}
article :deep(h2) {
    margin-top: 56px;
    font-size: 26px;
    font-weight: 700;
    line-height: 1.25;
    letter-spacing: -0.01em;
}
article :deep(h3) {
    margin-top: 28px;
    font-size: 18px;
    font-weight: 600;
}
article :deep(:is(p, ul)) {
    margin-top: 14px;
}
article :deep(> p:first-child) {
    margin-top: 0;
}
article :deep(ul) {
    padding-left: 20px;
    list-style: disc;
}
article :deep(li) {
    margin-top: 8px;
}
article :deep(li::marker) {
    color: var(--primary);
}
article :deep(a) {
    color: var(--primary);
    text-decoration: underline;
    text-underline-offset: 3px;
}
@media (min-width: 40rem) {
    article {
        padding: 56px 64px 64px;
    }
}
</style>
