<script setup lang="ts">
import InvoiceEditor from '@/Components/invoice/InvoiceEditor.vue';
import type { EditorProps } from '@/types/documents';

const props = defineProps<EditorProps>();
</script>

<template>
    <InvoiceEditor kind="estimate" v-bind="props" />
</template>
