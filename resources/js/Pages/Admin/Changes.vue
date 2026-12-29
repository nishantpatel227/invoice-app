<script setup lang="ts">
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ChangeList from '@/Components/admin/ChangeList.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import type { AdminChange } from '@/lib/admin';
import type { Paginated } from '@/types';

defineProps<{ changes: Paginated<AdminChange> }>();
</script>

<template>
    <AdminLayout title="Changes">
        <h1 class="text-2xl font-semibold">Changes</h1>
        <p class="mt-1 mb-6 text-sm text-muted-foreground">Everything done to people’s accounts from here.</p>
        <section class="panel">
            <ChangeList v-if="changes.data.length" :changes="changes.data" who />
            <p v-else class="text-sm text-muted-foreground">Nothing yet.</p>
        </section>
        <Pagination v-if="changes.last_page > 1" :page="changes" noun="changes" />
    </AdminLayout>
</template>
