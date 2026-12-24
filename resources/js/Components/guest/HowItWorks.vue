<script setup lang="ts">
const steps = [
    { title: 'Add your details', text: 'Your business name, address, tax number and logo.' },
    { title: 'Add your client and items', text: 'Quantity and rate. Tax is worked out for you.' },
    { title: 'Download the PDF', text: 'Save it and send it to your client.' },
];
</script>

<template>
    <section aria-labelledby="h-steps">
        <h2 id="h-steps" class="home-title">How it works</h2>
        <ol class="mt-6 grid gap-5 sm:mt-10 md:grid-cols-3 md:gap-10">
            <li v-for="(s, i) in steps" :key="s.title" class="flex gap-4">
                <span
                    class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-(--cta) text-lg font-bold text-(--cta-foreground)"
                    aria-hidden="true"
                    >{{ i + 1 }}</span
                >
                <div>
                    <h3 class="text-xl leading-snug font-semibold">{{ s.title }}</h3>
                    <p class="mt-1 text-pretty text-muted-foreground">{{ s.text }}</p>
                </div>
            </li>
        </ol>
    </section>
</template>
