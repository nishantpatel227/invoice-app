<script setup>
import InvoiceEditor from '@/Components/invoice/InvoiceEditor.vue';

const props = defineProps({
    invoice: Object,
    user: Object,
    clients: Array,
    usedNumbers: Array,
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
