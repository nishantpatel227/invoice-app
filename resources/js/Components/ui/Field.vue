<script setup lang="ts">
// Label + control + hint/error, so every form field looks and reads the same.
defineProps({
    label: String,
    for: String,
    error: String,
    hint: String,
    optional: Boolean,
});
</script>

<template>
    <div class="fld">
        <label v-if="label" :for="$props.for" class="lbl">
            {{ label }} <span v-if="optional" class="font-normal text-muted-foreground">(optional)</span>
        </label>
        <slot />
        <p v-if="error" class="err" role="alert">{{ error }}</p>
        <p v-else-if="hint" class="hint">{{ hint }}</p>
    </div>
</template>
