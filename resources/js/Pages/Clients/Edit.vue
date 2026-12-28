<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ClientForm from './Partials/ClientForm.vue';
import clientsRoutes from '@/routes/clients';
import type { Client } from '@/types';

const props = defineProps<{ client: Client }>();

const fields = [
    'type',
    'name',
    'company_name',
    'contact_person',
    'email',
    'phone_personal',
    'phone_business',
    'phone_extension',
    'billing_address_line1',
    'billing_address_line2',
    'billing_city',
    'billing_state',
    'billing_postal_code',
    'billing_country',
    'shipping_address_line1',
    'shipping_address_line2',
    'shipping_city',
    'shipping_state',
    'shipping_postal_code',
    'shipping_country',
    'tax_number',
    'currency',
    'notes',
    'receive_email',
    'is_active',
];
const form = useForm(Object.fromEntries(fields.map((f) => [f, props.client[f] ?? (['receive_email', 'is_active'].includes(f) ? true : '')])));
</script>

<template>
    <AuthenticatedLayout
        :title="`Edit ${client.name}`"
        :crumbs="[
            { label: 'Clients', href: clientsRoutes.index().url },
            { label: client.name, href: clientsRoutes.show(client.id).url },
        ]"
    >
        <div class="wide max-w-3xl">
            <ClientForm
                :form="form"
                submit-label="Save changes"
                :cancel-href="clientsRoutes.show(client.id).url"
                @submit="form.put(clientsRoutes.update(client.id).url)"
            />
        </div>
    </AuthenticatedLayout>
</template>
