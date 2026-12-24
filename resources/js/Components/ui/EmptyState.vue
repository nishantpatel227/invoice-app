<script setup lang="ts">
defineProps({ title: String, description: String, icon: [Object, Function] });
</script>

<template>
    <div class="sheet grid place-items-center px-6 py-14 text-center">
        <div class="max-w-sm">
            <span v-if="icon" class="mx-auto mb-4 grid h-12 w-12 place-items-center rounded-full bg-(--pill) text-primary"
                ><component :is="icon" class="h-6 w-6"
            /></span>
            <h3 class="text-base font-semibold">{{ title }}</h3>
            <p v-if="description" class="mt-1 text-sm text-muted-foreground">{{ description }}</p>
            <div v-if="$slots.default" class="mt-5 flex justify-center gap-3"><slot /></div>
        </div>
    </div>
</template>
