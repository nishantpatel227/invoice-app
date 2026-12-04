<script setup>
import { useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ClientForm from './Partials/ClientForm.vue';

const props = defineProps({ returnTo: String });

const form = useForm({
    type: 'business', name: '', company_name: '', contact_person: '', email: '',
    phone_personal: '', phone_business: '', phone_extension: '',
    billing_address_line1: '', billing_address_line2: '', billing_city: '', billing_state: '', billing_postal_code: '', billing_country: 'Canada',
    shipping_address_line1: '', shipping_address_line2: '', shipping_city: '', shipping_state: '', shipping_postal_code: '', shipping_country: 'Canada',
    tax_number: '', currency: '', notes: '', receive_email: true, is_active: true,
    return_to: props.returnTo,
});
</script>

<template>
    <AuthenticatedLayout title="New client" :crumbs="[{ label: 'Clients', href: route('clients.index') }]" :subtitle="returnTo ? 'You’ll go back to your invoice after saving.' : 'Save their details once and reuse them on every invoice.'">
        <div class="max-w-3xl">
            <ClientForm :form="form" :submit-label="returnTo ? 'Save and use on invoice' : 'Save client'" :cancel-href="returnTo ? route('invoices.create') : route('clients.index')" @submit="form.post(route('clients.store'))" />
        </div>
    </AuthenticatedLayout>
</template>
