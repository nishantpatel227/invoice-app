<script setup lang="ts">
// What an account adds, next to the dashboard
import LiveDashboard from '@/Components/guest/LiveDashboard.vue';
import { pricing, register } from '@/routes';
import { Link } from '@inertiajs/vue3';

defineProps<{ canRegister?: boolean }>();
</script>

<template>
    <section class="account band canopy" aria-labelledby="h-account">
        <div class="words">
            <h2 id="h-account" class="home-title">Billing clients every month?</h2>
            <p>A free account keeps every invoice in one place. The paid plan sends them, chases them and gets you paid.</p>
        </div>
        <div class="act">
            <Link v-if="canRegister" :href="register().url" class="btn-duo">Create a free account</Link>
            <Link :href="pricing().url" class="btn-duo quiet">See pricing</Link>
            <p>Try the paid plan free for 30 days, no card needed.</p>
        </div>
        <LiveDashboard class="app" />
    </section>
</template>

<style scoped>
/* Its padding and corners are .band's (app.css) */
.account {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 24px;
}
.words p {
    margin-top: 16px;
    color: var(--muted-foreground);
    font-size: 18px;
    text-wrap: balance;
}
.act {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
}
.act p {
    width: 100%;
    color: var(--muted-foreground);
    margin-top: 4px;
    text-align: center;
    text-wrap: balance;
}
@media (max-width: 39.99rem) {
    .act > a {
        width: 100%;
    }
}
@media (min-width: 40rem) {
    .act p {
        text-align: left;
    }
}
@media (min-width: 64rem) {
    .account {
        grid-template: 1fr 1fr / minmax(24rem, 2fr) minmax(0, 3fr);
        gap: 32px 48px;
    }
    .words {
        align-self: end;
    }
    .act {
        align-content: start;
    }
    .app {
        grid-area: 1 / 2 / 3 / 3;
        align-self: center;
    }
}
</style>
