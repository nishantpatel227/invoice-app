<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, CircleCheck } from 'lucide-vue-next';
import InvoFlowLogo from '@/Components/InvoFlowLogo.vue';
import { dashboard, login, register } from '@/routes';

defineProps({ canLogin: Boolean, canRegister: Boolean });
const user = usePage().props.auth.user;
</script>

<template>
    <Head title="Invoicing for freelancers" />
    <div class="glass-brand relative flex min-h-dvh flex-col overflow-hidden">
        <div class="hdr-glow"></div>
        <div class="absolute -right-32 -bottom-32 h-[28rem] w-[28rem] rounded-full bg-white/10 blur-3xl"></div>
        <header class="relative mx-auto flex w-full max-w-6xl items-center justify-between px-6 py-6">
            <span class="rounded-xl bg-white px-3 py-2 text-slate-900"><InvoFlowLogo class="h-7 w-auto" /></span>
            <nav v-if="canLogin" class="flex items-center gap-2">
                <Link v-if="user" :href="dashboard().url" class="btn-on-brand">Open dashboard<ArrowRight class="ic" /></Link>
                <template v-else>
                    <Link :href="login().url" class="rounded-lg px-4 py-2 text-sm font-medium text-white/90 hover:bg-white/15">Sign in</Link>
                    <Link v-if="canRegister" :href="register().url" class="btn-on-brand">Get started</Link>
                </template>
            </nav>
        </header>
        <main class="relative mx-auto grid w-full max-w-6xl flex-1 content-center px-6 pb-20">
            <h1 class="rise max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight md:text-6xl" style="--i: 1">
                Send the invoice. Get paid. Get back to work.
            </h1>
            <p class="rise mt-6 max-w-xl text-lg text-white/85" style="--i: 2">
                InvoFlow is invoicing for freelancers and solo businesses: a live preview while you type, Canadian taxes built in, and a dashboard
                that shows what’s overdue.
            </p>
            <div class="rise mt-10 flex flex-wrap gap-3" style="--i: 3">
                <Link :href="user ? dashboard().url : register().url" class="btn-on-brand btn-lg"
                    >{{ user ? 'Open dashboard' : 'Create a free account' }}<ArrowRight class="ic"
                /></Link>
            </div>
            <ul class="rise mt-12 flex flex-wrap gap-x-8 gap-y-3 text-sm text-white/85" style="--i: 4">
                <li v-for="t in ['Drafts saved as you type', 'Day and night mode', 'Works on your phone']" :key="t" class="flex items-center gap-2">
                    <CircleCheck class="h-4 w-4 text-sky-200" />{{ t }}
                </li>
            </ul>
        </main>
    </div>
</template>
