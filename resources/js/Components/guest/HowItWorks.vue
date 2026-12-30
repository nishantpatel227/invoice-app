<script setup lang="ts">
const steps = [
    { title: 'Add your details', text: 'Your business name, address, tax number and logo.' },
    { title: 'Add your client and items', text: 'Quantity and rate. Tax is worked out for you.' },
    { title: 'Download the PDF', text: 'Save it and send it to your client.' },
];
</script>

<template>
    <section aria-labelledby="h-steps">
        <h2 id="h-steps" class="home-title">How to make an invoice</h2>
        <ol class="steps">
            <li v-for="(s, i) in steps" :key="s.title">
                <span
                    class="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-cta text-lg font-bold text-cta-foreground"
                    aria-hidden="true"
                    >{{ i + 1 }}</span
                >
                <div>
                    <h3 class="text-xl font-semibold">{{ s.title }}</h3>
                    <p class="mt-1 text-pretty text-muted-foreground">{{ s.text }}</p>
                </div>
            </li>
        </ol>
    </section>
</template>

<style scoped>
/* One panel, the three numbers joined by a line: down on phones, across on computers */
.steps {
    margin-top: 24px;
    padding: 24px 20px;
    border-radius: var(--radius-xl);
    background: var(--card);
    box-shadow: var(--shadow-panel);
}
li {
    position: relative;
    display: flex;
    gap: 16px;
}
li:not(:last-child) {
    padding-bottom: 28px;
}
li:not(:last-child)::before {
    content: '';
    position: absolute;
    top: 44px;
    bottom: 0;
    left: 21px;
    width: 2px;
    background: var(--ice);
}
@media (min-width: 48rem) {
    .steps {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        margin-top: 40px;
        padding: 36px 40px;
    }
    li,
    li:not(:last-child) {
        flex-direction: column;
        padding: 0 32px 0 0;
    }
    li:not(:last-child)::before {
        inset: 21px 0 auto 44px;
        width: auto;
        height: 2px;
    }
}
</style>
