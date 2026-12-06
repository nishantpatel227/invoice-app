<script setup lang="ts">
import AppFooter from '@/Components/AppFooter.vue';
import { Head } from '@inertiajs/vue3';
import Toaster from '@/Components/ui/Toaster.vue';
import InvoFlowMark from '@/Components/InvoFlowMark.vue';
import type { Business } from '@/types';

// What clients see: the business's name and logo, never the app's navigation.
defineProps<{ title: string; business: Business }>();
</script>

<template>
    <Head :title="title" />
    <div class="min-h-dvh bg-muted/40">
        <header class="border-b border-border bg-card">
            <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-4 sm:px-6">
                <img v-if="business.logo_url" :src="business.logo_url" :alt="business.name" class="h-9 max-w-40 object-contain" />
                <span v-else class="grid h-9 w-9 place-items-center rounded-xl bg-primary text-sm font-semibold text-primary-foreground">{{
                    business.name?.charAt(0)
                }}</span>
                <div class="min-w-0">
                    <div class="truncate font-semibold">{{ business.name }}</div>
                    <div v-if="business.email || business.phone" class="truncate text-xs text-muted-foreground">
                        {{ [business.email, business.phone].filter(Boolean).join(' · ') }}
                    </div>
                </div>
            </div>
        </header>
        <main class="mx-auto max-w-6xl px-4 py-6 sm:px-6 sm:py-10"><slot /></main>
        <footer class="pb-8 text-center text-xs text-muted-foreground">
            <span class="inline-flex items-center gap-1.5"><InvoFlowMark class="h-3.5 w-3.5" />Sent with InvoFlow · this page is private to you</span>
            <AppFooter class="mt-2" center />
        </footer>
    </div>
    <Toaster />
</template>
