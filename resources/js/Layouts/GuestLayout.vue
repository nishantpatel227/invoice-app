<script setup lang="ts">
// Sign in, sign up and password pages: the form on a sheet, a plain blue panel beside it on computers
import AppFooter from '@/Components/AppFooter.vue';
import InvoLeafLogo from '@/Components/InvoLeafLogo.vue';
import ThemeSwitch from '@/Components/ui/ThemeSwitch.vue';
import Toaster from '@/Components/ui/Toaster.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{ title: string; subtitle?: string }>();
</script>

<template>
    <Head :title="title" />
    <PublicLayout class="auth">
        <div class="relative mx-auto grid min-h-dvh max-w-7xl gap-16 px-4 sm:px-8 lg:grid-cols-[5fr_6fr] lg:py-8">
            <div class="flex flex-col pb-6 lg:pb-0">
                <header class="hero-ink flex items-center justify-between px-1 py-4 sm:px-0">
                    <Link href="/" class="inline-block" aria-label="InvoLeaf home"><InvoLeafLogo class="logo-draw h-7 w-auto" /></Link>
                    <ThemeSwitch />
                </header>
                <main class="roomy mx-auto my-auto w-full max-w-md py-8 sm:py-12">
                    <h1 class="hero-ink home-title rise px-1 lg:text-[clamp(2.25rem,3.4vw,3rem)]!" style="--i: 1">{{ title }}</h1>
                    <p v-if="subtitle" class="hero-ink rise mt-4 px-1 text-lg text-pretty" style="--i: 2">{{ subtitle }}</p>
                    <div class="sheet rise mt-8" style="--i: 3"><slot /></div>
                </main>
                <AppFooter center />
            </div>
            <aside class="beside canopy max-lg:hidden">
                <h2 class="home-title">Invoices out the door in minutes. Paid on time.</h2>
            </aside>
        </div>
    </PublicLayout>
    <Toaster />
</template>

<style scoped>
.beside {
    position: relative;
    isolation: isolate;
    align-items: end;
    overflow: hidden;
    padding: 64px 56px;
    border-radius: 180px 32px;
}
.beside h2 {
    font-size: clamp(3rem, 4.6vw, 4.25rem);
}
/* One quiet leaf, no pattern */
.beside::before {
    content: '';
    position: absolute;
    z-index: -1;
    top: 0;
    right: 0;
    width: 68%;
    height: 56%;
    border-radius: 0 0 0 220px;
    background: rgb(90 140 255 / 0.16);
}
[data-theme='dark'] .beside::before {
    background: rgb(255 255 255 / 0.28);
}
@media (min-width: 64rem) {
    /* The panel is the leaf here */
    .auth :deep(.hero-field)::before {
        display: none;
    }
    .beside {
        display: grid;
    }
}
</style>
