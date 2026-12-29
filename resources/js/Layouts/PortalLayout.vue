<script setup lang="ts">
import AppFooter from '@/Components/AppFooter.vue';
import { Head } from '@inertiajs/vue3';
import Toaster from '@/Components/ui/Toaster.vue';
import InvoLeafMark from '@/Components/InvoLeafMark.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { initials } from '@/lib/utils';
import type { Business } from '@/types';
import { onMounted, ref } from 'vue';

// What clients see: the business's name and logo, never the app's navigation.
// contact: the email and phone under the name; off on a document page, whose invoice shows them already
// (so from laptop up the whole header goes: the invoice beside it starts with the same logo and name)
withDefaults(defineProps<{ title: string; business: Business; contact?: boolean }>(), { contact: true });

// A wide logo nearly always spells the name already; a square one is a symbol, so the name goes beside it
const logo = ref<HTMLImageElement>();
const symbol = ref(false);
const measure = () => (symbol.value = !!logo.value?.naturalWidth && logo.value.naturalWidth < logo.value.naturalHeight * 2);
onMounted(measure);
</script>

<template>
    <Head :title="title" />
    <PublicLayout client>
        <header class="hero-ink relative mx-auto flex max-w-6xl items-center gap-3 px-4 py-6 sm:px-8 sm:py-8" :class="!contact && 'lg:hidden'">
            <img
                v-if="business.logo_url"
                ref="logo"
                :src="business.logo_url"
                alt=""
                class="logo-plate h-12 max-w-44 object-contain"
                @load="measure"
            />
            <span v-else class="grid h-12 w-12 shrink-0 place-items-center rounded-md bg-button text-lg font-semibold text-button-foreground">{{
                initials(business.name)
            }}</span>
            <div class="min-w-0">
                <div class="truncate text-lg font-semibold" :class="business.logo_url && !symbol && 'sr-only'">{{ business.name }}</div>
                <div v-if="contact && (business.email || business.phone)" class="truncate text-sm">
                    {{ [business.email, business.phone].filter(Boolean).join(' · ') }}
                </div>
            </div>
        </header>
        <main class="relative mx-auto max-w-6xl px-4 pt-4 pb-20 sm:px-8 sm:pt-8 sm:pb-28"><slot /></main>
        <footer class="relative px-4 pb-10 text-center text-sm text-muted-foreground">
            <span class="inline-flex items-center gap-2"
                ><template v-if="business.shows_involeaf"><InvoLeafMark class="h-4 w-4" />Sent with InvoLeaf. </template>This page is private to
                you.</span
            >
            <AppFooter class="mt-3" center :show-pricing="business.shows_involeaf" />
        </footer>
    </PublicLayout>
    <Toaster />
</template>
