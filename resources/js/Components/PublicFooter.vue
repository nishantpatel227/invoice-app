<script setup lang="ts">
// Closes every public page: a dark band rising in the logo's leaf curve
import InvoLeafLogo from '@/Components/InvoLeafLogo.vue';
import ThemeSwitch from '@/Components/ui/ThemeSwitch.vue';
import { login, pricing, privacy, register, terms } from '@/routes';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// The home page has its own floating day/night switch
defineProps<{ home?: boolean }>();

const page = usePage();
const links = computed(() => [
    { label: 'Pricing', href: pricing().url },
    { label: 'Privacy', href: privacy().url },
    { label: 'Terms', href: terms().url },
    ...(page.props.auth?.user
        ? []
        : [
              { label: 'Sign in', href: login().url },
              { label: 'Create a free account', href: register().url },
          ]),
]);
</script>

<template>
    <footer class="foot">
        <div class="mx-auto grid max-w-7xl gap-10 px-5 sm:px-8 lg:grid-cols-[1fr_auto] lg:items-end">
            <div>
                <Link href="/" class="inline-block" aria-label="InvoLeaf home"><InvoLeafLogo class="h-10 w-auto sm:h-14" /></Link>
                <p class="mt-5 max-w-sm text-lg text-balance">Free invoices for freelancers and small businesses.</p>
            </div>
            <nav class="links" aria-label="Footer">
                <Link v-for="l in links" :key="l.href" :href="l.href">{{ l.label }}</Link>
            </nav>
            <div class="flex min-h-8 items-center justify-between gap-6 lg:col-span-2">
                <p class="text-sm">
                    <template v-if="page.props.appVersion">InvoLeaf v{{ page.props.appVersion }}</template>
                </p>
                <ThemeSwitch v-if="!home" />
            </div>
        </div>
    </footer>
</template>

<style scoped>
.foot {
    position: relative;
    margin-top: 144px;
    padding: 88px 0 104px;
    border-radius: 120px 0 0;
    background: #0f1f56;
    color: #d3e2ff;
}
[data-theme='dark'] .foot {
    background: var(--canopy);
}
/* The logo's blue parts turn white on blue */
.foot :deep([class*='fill-[']) {
    fill: #ffffff;
}
.links {
    display: grid;
    grid-template-columns: auto auto;
    justify-content: start;
    column-gap: 40px;
}
.links a {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    color: #ffffff;
    font-size: 17px;
    font-weight: 500;
    text-underline-offset: 5px;
}
.links a:hover {
    text-decoration: underline;
}
@media (min-width: 64rem) {
    .foot {
        margin-top: 208px;
        padding: 128px 0 64px;
        border-radius: 280px 0 0;
    }
    .links {
        display: flex;
        gap: 32px;
    }
}
</style>
