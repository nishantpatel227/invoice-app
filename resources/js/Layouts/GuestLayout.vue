<script setup lang="ts">
// Sign in, sign up and password pages: the form on a sheet, a blue panel with the leaf beside it on computers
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
        <div class="page relative mx-auto grid min-h-dvh max-w-7xl gap-16 px-4 sm:px-8 lg:grid-cols-[5fr_6fr] lg:py-4">
            <div class="side flex flex-col pb-6 lg:px-4 lg:pb-0">
                <header class="hero-ink mx-auto flex w-full max-w-md items-center py-4 lg:py-1">
                    <Link href="/" class="tap-area inline-block" aria-label="InvoLeaf home"
                        ><InvoLeafLogo class="logo-draw logo w-auto" :class="!draw && 'drawn'"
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
/* The same leaves as the home page. Blue only: gold blended into it turned grey, so gold is its own small leaf */
.auth :deep(.hero-field)::before,
.beside::before {
    background: var(--leaves), linear-gradient(135deg, var(--leaf-a), var(--leaf-b));
}
.logo {
    height: 36px;
}
/* --highlight-on-panel: bright gold on the navy panel by day, deep gold on the pale blue panel at night */
.paid {
    color: var(--highlight-on-panel);
}
.beside {
    position: relative;
    isolation: isolate;
    align-items: end;
    overflow: hidden;
}
.beside::before,
.beside::after {
    content: '';
    position: absolute;
    z-index: -1;
}
.beside::before {
    top: 0;
    right: 0;
    width: 74%;
    height: var(--leaf-h, 58%);
    border-radius: 260px 0;
}
/* The small gold leaf in the large one's bottom left corner */
.beside::after {
    bottom: calc(100% - var(--leaf-h, 58%));
    left: 26%;
    width: 92px;
    height: 92px;
    border-radius: 46px 0;
    background: var(--highlight-on-panel);
}
[data-theme='dark'] .beside::after {
    background: var(--highlight);
}
.beside h2 {
    font-size: clamp(3rem, 4.6vw, 4.25rem);
}
@media (min-width: 64rem) {
    /* The leaf is in the panel here */
    .auth :deep(.hero-field)::before {
        display: none;
    }
    /* Exactly one screen, never a page that scrolls. A form longer than the screen scrolls beside the panel */
    .page {
        height: 100dvh;
    }
    .side {
        min-height: 0;
        overflow-y: auto;
    }
    .beside {
        display: grid;
        min-height: 0;
    }
    .logo {
        height: 40px;
    }
    /* The form fits a laptop screen without scrolling */
    .roomy :deep(.field) {
        height: 44px;
    }
}
/* Low laptop windows: the same form, closer together */
@media (min-width: 64rem) and (max-height: 45rem) {
    .logo {
        height: 32px;
    }
    .side header {
        padding-block: 0;
    }
    .roomy {
        padding-block: 4px;
    }
    .form-title {
        font-size: 1.75rem;
    }
    .sheet {
        margin-top: 10px;
        padding-block: 16px;
    }
    .sheet :deep(form) {
        gap: 8px;
    }
    .roomy :deep(.field),
    .sheet :deep(:is(.btn-duo, .btn-primary)) {
        height: 40px;
        min-height: 40px;
    }
    .sheet > :deep(p:last-child) {
        margin-top: 8px;
    }
    .beside {
        --leaf-h: 48%;
    }
    .beside h2 {
        font-size: 3rem;
    }
}
</style>
