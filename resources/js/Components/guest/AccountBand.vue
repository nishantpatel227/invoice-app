<script setup lang="ts">
// What an account adds, next to the dashboard
import LiveDashboard from '@/Components/guest/LiveDashboard.vue';
import { pricing, register } from '@/routes';
import { Link } from '@inertiajs/vue3';

defineProps<{ canRegister?: boolean }>();
</script>

<template>
    <section class="band canopy" aria-labelledby="h-account">
        <div class="words">
            <h2 id="h-account" class="home-title">Billing clients every month?</h2>
            <p>A free account keeps every invoice in one place. The paid plan sends them, chases them and gets you paid.</p>
        </div>
        <div class="act">
            <Link v-if="canRegister" :href="register().url" class="btn-duo">Create a free account</Link>
            <Link :href="pricing().url" class="btn-duo second">See pricing</Link>
            <p>Try the paid plan free for 30 days, no card needed.</p>
        </div>
        <LiveDashboard class="app" />
    </section>
</template>

<style scoped>
/* The leaf from the logo */
.band {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 24px;
    overflow: hidden;
    padding: 40px 20px 52px;
    border-radius: 72px 20px;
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
/* Night swaps them: a light band on the dark page */
[data-theme='dark'] .band {
    --foreground: #0f1f56;
    --muted-foreground: #1c2f6e;
    --ring: #0f1f56;
    background: linear-gradient(135deg, #c4e4ff, #7fbafc);
}
/* Same floating buttons as the rest of the page, lit for the band */
.act .btn-duo.btn-duo {
    --face: #ffffff;
    --second: #a6d8ff;
    --ink: #0f1f56;
    box-shadow:
        0 2px 4px rgb(0 0 0 / 0.25),
        0 16px 28px -8px rgb(0 0 0 / 0.65);
}
.act .btn-duo.second {
    --face: #4566cc;
    --second: #2b63d9;
    --ink: #ffffff;
}
[data-theme='dark'] .act .btn-duo.btn-duo {
    --face: #0f1f56;
    --second: #2b63d9;
    --ink: #ffffff;
    box-shadow:
        0 2px 4px rgb(9 18 56 / 0.2),
        0 14px 26px -8px rgb(9 18 56 / 0.55);
}
[data-theme='dark'] .act .btn-duo.second {
    --face: #ffffff;
    --second: #d3eaff;
    --ink: #0f1f56;
}
@media (max-width: 39.99rem) {
    .act > a {
        width: 100%;
    }
}
@media (min-width: 40rem) {
    .band {
        padding: 56px 48px;
        border-radius: 120px 28px;
    }
    .act p {
        text-align: left;
    }
}
@media (min-width: 64rem) {
    .band {
        grid-template: 1fr 1fr / minmax(24rem, 2fr) minmax(0, 3fr);
        gap: 32px 48px;
        padding: 72px 56px 72px 64px;
        border-radius: 180px 32px;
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
