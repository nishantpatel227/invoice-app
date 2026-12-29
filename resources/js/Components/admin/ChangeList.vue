<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { AdminChange } from '@/lib/admin';
import usersRoutes from '@/routes/admin/users';

// `who`: name the account on each row (the page of all changes); one user's own page doesn't repeat it
defineProps<{ changes: AdminChange[]; who?: boolean }>();
</script>

<template>
    <ul class="divide-y divide-border text-sm">
        <li v-for="c in changes" :key="c.id" class="py-3 first:pt-0 last:pb-0" data-test="change">
            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                <span class="font-medium">{{ c.summary }}</span>
                <span class="text-xs text-muted-foreground">{{ c.by }} · {{ c.at }}</span>
            </div>
            <p v-if="who" class="mt-1 break-all">
                <Link v-if="c.exists" :href="usersRoutes.show(c.userId).url" class="text-primary hover:underline">{{ c.email }}</Link>
                <span v-else class="text-muted-foreground">Deleted account #{{ c.userId }}</span>
            </p>
            <p v-if="c.detail" class="mt-1 break-words text-muted-foreground">{{ c.detail }}</p>
            <p v-if="c.reason" class="mt-1 break-words text-muted-foreground">Why: {{ c.reason }}</p>
        </li>
    </ul>
</template>
