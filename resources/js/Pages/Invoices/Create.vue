<script setup>
import InvoiceEditor from '@/Components/invoice/InvoiceEditor.vue';

defineProps({
    user: Object,
    nextInvoiceNumber: String,
    clients: Array,
    usedNumbers: Array,
    clientId: Number,
});
</script>

<template>
    <InvoiceEditor :user="user" :next-invoice-number="nextInvoiceNumber" :clients="clients" :used-numbers="usedNumbers" :client-id="clientId" />
</template>
