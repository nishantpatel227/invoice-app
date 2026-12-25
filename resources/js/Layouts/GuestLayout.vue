<script setup lang="ts">
// Sign in, sign up and password pages: the form on a sheet, a plain blue panel beside it on computers
import AppFooter from '@/Components/AppFooter.vue';
import InvoLeafLogo from '@/Components/InvoLeafLogo.vue';
import Toaster from '@/Components/ui/Toaster.vue';
import { firstLogoDraw } from '@/lib/logoDraw';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{ title: string; subtitle?: string }>();
// The logo draws once per visit, shared with the public header (#128)
const draw = firstLogoDraw();
</script>

<template>
    <Head :title="title" />
    <PublicLayout class="auth">
        <div class="relative mx-auto grid min-h-dvh max-w-7xl gap-16 px-4 sm:px-8 lg:grid-cols-[5fr_6fr] lg:py-4">
            <div class="flex flex-col pb-6 lg:pb-0">
                <header class="hero-ink flex items-center justify-between py-4 lg:py-1">
                    <Link href="/" class="inline-block" aria-label="InvoLeaf home"
                        ><InvoLeafLogo class="logo-draw h-7 w-auto" :class="!draw && 'drawn'"
                    /></Link>
                </header>
                <main class="roomy mx-auto my-auto w-full max-w-md py-8 lg:py-3">
                    <h1 class="hero-ink home-title form-title rise" style="--i: 1">{{ title }}</h1>
                    <p v-if="subtitle" class="hero-ink rise mt-4 text-lg text-pretty lg:mt-1.5 lg:text-base" style="--i: 2">{{ subtitle }}</p>
                    <div class="sheet rise mt-8 lg:mt-4" style="--i: 3"><slot /></div>
                </main>
                <footer><AppFooter center /></footer>
            </div>
            <aside class="beside band canopy max-lg:hidden">
                <h2 class="home-title">Invoices out the door in minutes. <span class="paid">Paid on time.</span></h2>
            </aside>
        </div>
    </PublicLayout>
    <Toaster />
</template>

<style scoped>
/* The backdrop never makes a short page scroll */
.auth :deep(.hero-field) {
    max-height: 100%;
}
/* The third colour on the sign-in pages (#175): the backdrop's leaf turns from blue to gold, and getting paid is gold */
/* Gold at the top right, the part beside the title that the form doesn't cover */
.auth :deep(.hero-field)::before {
    background: linear-gradient(215deg, var(--highlight-glow), var(--leaf-b) 42%, var(--leaf-a));
}
/* --highlight-on-panel: bright gold on the navy panel by day, deep gold on the pale blue panel at night */
.paid {
    color: var(--highlight-on-panel);
}
.beside {
    align-items: end;
    overflow: hidden;
}
.beside h2 {
    font-size: clamp(3rem, 4.6vw, 4.25rem);
}
@media (min-width: 64rem) {
    /* The panel is the leaf here */
    .auth :deep(.hero-field)::before {
        display: none;
    }
    /* Stays in view, one screen tall, when a form is longer than the screen */
    .beside {
        position: sticky;
        top: 16px;
        display: grid;
        height: calc(100dvh - 32px);
    }
    /* The form fits a laptop screen without scrolling */
    .roomy :deep(.field) {
        height: 44px;
    }
}
</style>
