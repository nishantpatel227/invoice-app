<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppFooter from '@/Components/AppFooter.vue';
import { CircleCheck } from 'lucide-vue-next';
import InvoLeafLogo from '@/Components/InvoLeafLogo.vue';
import Toaster from '@/Components/ui/Toaster.vue';

defineProps({ title: { type: String, required: true }, subtitle: String });
</script>

<template>
    <Head :title="title" />
    <div class="grid min-h-dvh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
        <!-- Brand panel -->
        <aside class="relative hidden overflow-hidden canopy p-12 lg:flex lg:flex-col">
            <Link href="/" class="relative w-max" aria-label="InvoLeaf home"><InvoLeafLogo class="logo-draw h-7 w-auto" /></Link>
            <div class="relative mt-auto max-w-md">
                <h2 class="rise text-4xl leading-tight font-semibold tracking-tight" style="--i: 1">
                    Invoices out the door in minutes. Paid on time.
                </h2>
                <ul class="mt-8 grid gap-4 text-muted-foreground">
                    <li
                        v-for="(t, i) in [
                            'A live preview while you type, saved as you go',
                            'See what’s overdue the moment you sign in',
                            'Canadian taxes and every currency your clients use',
                        ]"
                        :key="t"
                        class="rise flex items-start gap-3"
                        :style="{ '--i': i + 2 }"
                    >
                        <CircleCheck class="mt-0.5 h-5 w-5 shrink-0 text-primary" />{{ t }}
                    </li>
                </ul>
            </div>
            <p class="relative mt-12 text-sm text-muted-foreground">Built for freelancers and solo businesses.</p>
        </aside>

        <!-- Form -->
        <main class="flex flex-col px-6 py-10 sm:px-12">
            <Link href="/" class="mb-10 w-max text-foreground lg:hidden" aria-label="InvoLeaf home"
                ><InvoLeafLogo class="logo-draw h-7 w-auto"
            /></Link>
            <div class="my-auto w-full max-w-sm self-center">
                <h1 class="rise text-2xl font-semibold tracking-tight" style="--i: 1">{{ title }}</h1>
                <p v-if="subtitle" class="rise mt-1.5 text-sm text-muted-foreground" style="--i: 2">{{ subtitle }}</p>
                <div class="rise mt-8" style="--i: 3"><slot /></div>
            </div>
            <AppFooter class="mt-10" center />
        </main>
    </div>
    <Toaster />
</template>
