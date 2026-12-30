<script setup lang="ts">
// Questions on the home and pricing pages. The open one turns dark blue (light blue at night), like the account band.
import { Plus } from 'lucide-vue-next';

defineProps<{ title: string; intro: string; items: { q: string; a: string }[] }>();
</script>

<template>
    <section class="grid gap-8 lg:grid-cols-[1fr_1.6fr] lg:gap-16" aria-labelledby="h-faq">
        <div>
            <h2 id="h-faq" class="home-title">{{ title }}</h2>
            <p class="mt-3 text-lg text-pretty text-muted-foreground">{{ intro }}</p>
        </div>
        <div class="grid content-start gap-3">
            <details v-for="(f, i) in items" :key="f.q" name="questions" :open="i === 0">
                <summary>
                    {{ f.q }}<span class="plus"><Plus class="ic-md" aria-hidden="true" /></span>
                </summary>
                <p>{{ f.a }}</p>
            </details>
        </div>
    </section>
</template>

<style scoped>
details {
    interpolate-size: allow-keywords;
    border-radius: var(--radius-xl);
    background: var(--card);
    transition:
        background-color var(--dur-base),
        color var(--dur-base);
}
details[open] {
    background: var(--navy);
    color: white;
}
[data-theme='dark'] details[open] {
    background: var(--band-light);
    color: var(--navy);
}
summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    min-height: 64px;
    padding: 14px 14px 14px 24px;
    border-radius: inherit;
    font-size: 18px;
    font-weight: 600;
    line-height: 1.35;
    list-style: none;
    cursor: pointer;
}
summary::-webkit-details-marker {
    display: none;
}
.plus {
    display: grid;
    flex: none;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: var(--pill);
    color: var(--pill-foreground);
    transition:
        transform var(--dur-slow) var(--ease-out),
        background-color var(--dur-fast);
}
@media (hover: hover) {
    summary:hover .plus {
        background: var(--pill-hover);
    }
}
details[open] .plus {
    transform: rotate(45deg);
}
details p {
    max-width: 62ch;
    padding: 2px 24px 26px;
    text-wrap: pretty;
}
details[open] p {
    color: var(--on-navy-text);
}
[data-theme='dark'] details[open] p {
    color: var(--band-light-text);
}
@media (prefers-reduced-motion: no-preference) {
    details::details-content {
        height: 0;
        overflow: clip;
        transition:
            height var(--dur-slow) var(--ease-out),
            content-visibility var(--dur-slow) allow-discrete;
    }
    details[open]::details-content {
        height: auto;
    }
}
@media (min-width: 64rem) {
    summary {
        min-height: 72px;
        padding: 16px 18px 16px 32px;
        font-size: 20px;
    }
    details p {
        padding: 2px 32px 30px;
    }
}
</style>
