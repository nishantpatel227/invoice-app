<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { CircleCheck } from 'lucide-vue-next';
import InvoFlowLogo from '@/Components/InvoFlowLogo.vue';
import Toaster from '@/Components/ui/Toaster.vue';

defineProps({ title: { type: String, required: true }, subtitle: String });

const page = usePage();
</script>

<template>
    <Head :title="title" />
    <div class="grid min-h-dvh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
        <!-- Brand panel -->
        <aside class="glass-brand relative hidden overflow-hidden p-12 lg:flex lg:flex-col">
            <div class="hdr-glow"></div>
            <div class="absolute -right-24 -bottom-24 h-96 w-96 rounded-full bg-white/10 blur-3xl"></div>
            <Link href="/" class="relative w-max rounded-xl bg-white px-3 py-2 text-slate-900" aria-label="InvoFlow home"
                ><InvoFlowLogo class="h-7 w-auto"
            /></Link>
            <div class="relative mt-auto max-w-md">
                <h2 class="rise text-4xl leading-tight font-semibold tracking-tight" style="--i: 1">
                    Invoices out the door in minutes. Paid on time.
                </h2>
                <ul class="mt-8 grid gap-4 text-white/90">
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
                        <CircleCheck class="mt-0.5 h-5 w-5 shrink-0 text-sky-200" />{{ t }}
                    </li>
                </ul>
            </div>
            <p class="relative mt-12 text-sm text-white/60">Built for freelancers and solo businesses.</p>
        </aside>

        <!-- Form -->
        <main class="flex flex-col px-6 py-10 sm:px-12">
            <Link href="/" class="mb-10 w-max text-foreground lg:hidden" aria-label="InvoFlow home"><InvoFlowLogo class="h-7 w-auto" /></Link>
            <div class="my-auto w-full max-w-sm self-center">
                <h1 class="rise text-2xl font-semibold tracking-tight" style="--i: 1">{{ title }}</h1>
                <p v-if="subtitle" class="rise mt-1.5 text-sm text-muted-foreground" style="--i: 2">{{ subtitle }}</p>
                <div class="rise mt-8" style="--i: 3"><slot /></div>
            </div>
            <footer class="mt-10 text-center text-xs text-muted-foreground">InvoFlow v{{ page.props.appVersion }}</footer>
        </main>
    </div>
    <Toaster />
</template>
