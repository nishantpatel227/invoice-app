<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import ClientForm from './Partials/ClientForm.vue';

const props = defineProps({
  client: Object,
});

const form = useForm({
  ...props.client,
  
  is_active: Boolean(props.client.is_active),
  receive_email: Boolean(props.client.receive_email), 
});

const submit = () => {
  form.put(route('clients.update', props.client.id));
};
</script>

<template>
  <Head :title="`Edit Client: ${props.client.name}`" />
  <AuthenticatedLayout>
    <template #header>
      <h2 class="text-xl font-semibold text-gray-800">Edit Client</h2>
    </template>

    <div class="py-10">
      <div class="max-w-6xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white p-6 rounded-sm shadow-sm">
          <ClientForm
            :form="form"
            :errors="form.errors"
            :isEdit="true"
            :onSubmit="submit"
          />
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
