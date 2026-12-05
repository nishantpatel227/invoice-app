<script setup>
import InvoiceEditor from '@/Components/invoice/InvoiceEditor.vue';

const props = defineProps({
    user: Object,
    nextInvoiceNumber: String,
    clients: Array,
    usedNumbers: Array,
    clientId: Number,
    products: Array,
    taxCodes: Object,
    taxByProvince: Object,
    provinces: Object,
    business: Object,
    defaults: Object,
});
</script>

<template>
    <InvoiceEditor kind="invoice" v-bind="props" />
</template>
