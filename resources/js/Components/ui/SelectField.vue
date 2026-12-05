<script setup lang="ts">
import { ChevronDown } from 'lucide-vue-next';

defineOptions({ inheritAttrs: false });
const model = defineModel();
defineProps({ class: String });
</script>

<template>
    <div class="relative" :class="$props.class">
        <select v-model="model" v-bind="$attrs" class="field">
            <slot />
        </select>
        <ChevronDown class="ic pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-muted-foreground" />
    </div>
</template>
