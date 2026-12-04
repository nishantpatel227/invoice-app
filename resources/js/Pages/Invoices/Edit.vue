<script setup>
import InvoiceEditor from '@/Components/invoice/InvoiceEditor.vue';

defineProps({
    invoice: Object,
    user: Object,
    clients: Array,
    usedNumbers: Array,
});
</script>

<template>
    <InvoiceEditor :invoice="invoice" :user="user" :clients="clients" :used-numbers="usedNumbers" />
</template>
