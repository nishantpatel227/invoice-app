<script setup lang="ts">
// Questions on the home and pricing pages. The open one turns dark blue (light blue at night), like the account band.
import { Plus } from 'lucide-vue-next';

defineProps<{ items: { q: string; a: string }[] }>();
</script>

<template>
    <section class="grid gap-8 lg:grid-cols-[1fr_1.6fr] lg:gap-16" aria-labelledby="h-faq">
        <h2 id="h-faq" class="home-title">Questions</h2>
        <div class="grid content-start gap-3">
            <details v-for="(f, i) in items" :key="f.q" name="questions" :open="i === 0">
                <summary>
                    {{ f.q }}<span class="plus"><Plus class="h-5 w-5" aria-hidden="true" /></span>
                </summary>
                <p>{{ f.a }}</p>
            </details>
        </div>
    </section>
</template>

<style scoped>
details {
    interpolate-size: allow-keywords;
    border-radius: 20px;
    background: var(--card);
    transition:
        background-color 0.3s,
        color 0.3s,
        border-radius 0.4s var(--ease-out);
}
details[open] {
    border-radius: 44px 14px;
    background: #0f1f56;
    color: #ffffff;
}
[data-theme='dark'] details[open] {
    background: #b5dcff;
    color: #0f1f56;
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
        transform 0.35s var(--ease-out),
        background-color 0.2s;
}
summary:hover .plus {
    background: var(--pill-hover);
}
details[open] .plus {
    transform: rotate(45deg);
}
p {
    max-width: 62ch;
    padding: 2px 24px 26px;
    text-wrap: pretty;
}
details[open] p {
    color: #e3edff;
}
[data-theme='dark'] details[open] p {
    color: #1c2f6e;
}
@media (prefers-reduced-motion: no-preference) {
    details::details-content {
        height: 0;
        overflow: clip;
        transition:
            height 0.35s var(--ease-out),
            content-visibility 0.35s allow-discrete;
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
    p {
        padding: 2px 32px 30px;
    }
}
</style>
