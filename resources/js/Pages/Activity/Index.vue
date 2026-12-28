<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, History } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ActivityTimeline from '@/Components/activity/ActivityTimeline.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import type { HistoryEntry } from '@/types';
import activityRoutes from '@/routes/activity';

defineProps<{ type?: string; entries: HistoryEntry[]; next?: string | null; prev?: string | null }>();

const types = [
    { value: 'all', label: 'Everything' },
    { value: 'invoice', label: 'Invoices' },
    { value: 'client', label: 'Clients' },
    { value: 'expense', label: 'Expenses' },
    { value: 'team', label: 'Team' },
];
const show = (value: string) =>
    router.get(activityRoutes.index().url, value === 'all' ? {} : { type: value }, { preserveScroll: true, preserveState: true });
</script>

<template>
    <AuthenticatedLayout title="Activity" subtitle="Who did what in this team, newest first. Kept for a year.">
        <div class="rise seg mb-6 w-max" role="tablist" aria-label="Show" style="--i: 1">
            <button
                v-for="t in types"
                :key="t.value"
                type="button"
                role="tab"
                :aria-selected="type === t.value"
                :class="{ on: type === t.value }"
                @click="show(t.value)"
            >
                {{ t.label }}
            </button>
        </div>

        <section v-if="entries.length" class="wide panel rise max-w-3xl" style="--i: 2">
            <ActivityTimeline :entries="entries" grouped />
            <nav v-if="next || prev" class="mt-8 flex justify-between" aria-label="Pages">
                <Link v-if="prev" :href="prev" class="btn-secondary btn-sm" preserve-scroll><ChevronLeft class="ic" />Newer</Link><span v-else></span>
                <Link v-if="next" :href="next" class="btn-secondary btn-sm" preserve-scroll>Older<ChevronRight class="ic" /></Link>
            </nav>
        </section>
        <EmptyState
            v-else
            :icon="History"
            title="Nothing here yet"
            description="Creating, editing, sending and deleting invoices and clients shows up here, with who did it."
            class="rise"
            style="--i: 2"
        />
    </AuthenticatedLayout>
</template>
