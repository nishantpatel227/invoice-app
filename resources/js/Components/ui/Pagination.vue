<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';

// Takes a Laravel paginator as given by Inertia.
defineProps({ page: { type: Object, required: true }, noun: { type: String, default: 'results' } });
</script>

<template>
    <div v-if="page.total > 0" class="flex flex-wrap items-center justify-between gap-3 border-t border-border px-5 py-3 text-sm">
        <span class="text-muted-foreground">{{ page.from }}–{{ page.to }} of {{ page.total }} {{ noun }}</span>
        <nav v-if="page.last_page > 1" class="flex items-center gap-1" aria-label="Pagination">
            <template v-for="(link, i) in page.links" :key="i">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    preserve-state
                    class="pg"
                    :class="{ on: link.active }"
                    :aria-current="link.active ? 'page' : undefined"
                    :aria-label="i === 0 ? 'Previous page' : i === page.links.length - 1 ? 'Next page' : `Page ${link.label}`"
                >
                    <ChevronLeft v-if="i === 0" class="ic" />
                    <ChevronRight v-else-if="i === page.links.length - 1" class="ic" />
                    <span v-else>{{ link.label }}</span>
                </Link>
                <span v-else class="pg pointer-events-none opacity-40" aria-hidden="true">
                    <ChevronLeft v-if="i === 0" class="ic" />
                    <ChevronRight v-else-if="i === page.links.length - 1" class="ic" />
                    <span v-else>{{ link.label }}</span>
                </span>
            </template>
        </nav>
    </div>
</template>
