<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Plus, Search } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Avatar from '@/Components/ui/Avatar.vue';
import AdminActionDialog from '@/Components/admin/AdminActionDialog.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import SortHeader from '@/Components/ui/SortHeader.vue';
import { useFilters } from '@/Composables/useFilters';
import { levels, type AdminActionSpec, type Level } from '@/lib/admin';
import { formatDate } from '@/lib/dates';
import usersRoutes from '@/routes/admin/users';
import type { Paginated } from '@/types';

interface UserRow {
    id: number;
    name: string;
    email: string;
    business: string | null;
    level: Level;
    trialEnds: string | null;
    blocked: boolean;
    joined: string;
    lastActive: string | null;
}

const props = defineProps<{
    users: Paginated<UserRow>;
    filters: { q: string; level: string; sort: string; dir: string };
    counts: Record<string, number>;
    newThisMonth: number;
}>();

const { filters, loading, sortBy } = useFilters(usersRoutes.index().url, { ...props.filters });
const rows = computed(() => props.users.data);
const tabs = [
    { value: 'all', label: 'All' },
    { value: 'pro', label: 'Pro' },
    { value: 'gift', label: 'Pro for free' },
    { value: 'trial', label: 'Trial' },
    { value: 'ending', label: 'Trial ending soon' },
    { value: 'free', label: 'Free' },
    { value: 'blocked', label: 'Blocked' },
];
const action = ref<AdminActionSpec | null>(null);
const add = () =>
    (action.value = {
        title: 'Add a user',
        description: 'They get an email to choose their own password. Their account starts on the free plan.',
        confirm: 'Create account',
        method: 'post',
        url: usersRoutes.store().url,
        fields: [
            { name: 'name', label: 'Name', type: 'text' },
            { name: 'email', label: 'Email', type: 'email' },
        ],
    });
const clear = () => Object.assign(filters, { q: '', level: 'all' });
</script>

<template>
    <AdminLayout title="Users">
        <div class="mb-6 flex items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold">Users</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ newThisMonth ? `${newThisMonth} new this month` : 'No new sign-ups this month' }}
                </p>
            </div>
            <button type="button" class="btn-primary" @click="add"><Plus class="ic" />Add user</button>
        </div>

        <div class="seg mb-4 md:w-max" role="tablist" aria-label="Membership">
            <button
                v-for="t in tabs"
                :key="t.value"
                type="button"
                role="tab"
                :aria-selected="filters.level === t.value"
                class="flex items-center gap-2 whitespace-nowrap"
                :class="{ on: filters.level === t.value }"
                @click="filters.level = t.value"
            >
                {{ t.label }}<span class="num rounded-sm px-2 text-xs">{{ counts[t.value] }}</span>
            </button>
        </div>

        <section class="panel p-0">
            <div class="p-4">
                <div class="relative max-w-md">
                    <Search class="ic absolute top-1/2 left-3 -translate-y-1/2 text-muted-foreground" />
                    <input v-model="filters.q" type="search" class="field pl-10" placeholder="Name, email, business" aria-label="Search users" />
                </div>
            </div>
            <div :class="loading && 'opacity-60 transition-opacity'">
                <div v-if="rows.length" class="relative hidden overflow-x-auto md:block">
                    <table class="w-full text-sm">
                        <thead class="bg-muted/60 text-left text-xs text-muted-foreground">
                            <tr>
                                <th class="px-4 py-3">
                                    <SortHeader column="name" :sort="filters.sort" :dir="filters.dir" @sort="sortBy($event)">Person</SortHeader>
                                </th>
                                <th class="px-2 py-3 font-medium">Business</th>
                                <th class="px-2 py-3 font-medium">Membership</th>
                                <th class="px-2 py-3">
                                    <SortHeader column="created_at" :sort="filters.sort" :dir="filters.dir" @sort="sortBy($event, 'desc')"
                                        >Joined</SortHeader
                                    >
                                </th>
                                <th class="px-4 py-3">
                                    <SortHeader column="last_active_at" :sort="filters.sort" :dir="filters.dir" @sort="sortBy($event, 'desc')"
                                        >Last active</SortHeader
                                    >
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="u in rows"
                                :key="u.id"
                                class="cursor-pointer transition-colors hover:bg-muted/60"
                                @click="router.visit(usersRoutes.show(u.id).url)"
                            >
                                <td class="max-w-72 px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        <Avatar :name="u.name" />
                                        <div class="min-w-0">
                                            <Link
                                                :href="usersRoutes.show(u.id).url"
                                                class="block truncate font-medium hover:text-primary"
                                                @click.stop
                                                >{{ u.name }}</Link
                                            >
                                            <span class="block truncate text-xs text-muted-foreground">{{ u.email }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="max-w-56 truncate px-2 py-3">{{ u.business ?? '—' }}</td>
                                <td class="px-2 py-3 whitespace-nowrap">
                                    <span v-if="u.blocked" class="badge b-overdue">Blocked</span>
                                    <span v-else class="badge" :class="levels[u.level].badge">{{ levels[u.level].label }}</span>
                                    <span v-if="u.trialEnds" class="ml-2 text-xs text-muted-foreground">ends {{ formatDate(u.trialEnds) }}</span>
                                </td>
                                <td class="px-2 py-3 whitespace-nowrap text-muted-foreground">{{ formatDate(u.joined) }}</td>
                                <td class="px-4 py-3 whitespace-nowrap text-muted-foreground">{{ formatDate(u.lastActive) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <ul class="divide-y divide-border md:hidden">
                    <li v-for="u in rows" :key="u.id">
                        <Link :href="usersRoutes.show(u.id).url" class="flex items-center gap-3 px-4 py-3">
                            <Avatar :name="u.name" />
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium">{{ u.name }}</div>
                                <div class="truncate text-xs text-muted-foreground">{{ u.email }}</div>
                            </div>
                            <div class="shrink-0 text-right">
                                <span v-if="u.blocked" class="badge b-overdue">Blocked</span>
                                <span v-else class="badge" :class="levels[u.level].badge">{{ levels[u.level].label }}</span>
                                <div class="mt-1 text-xs text-muted-foreground">
                                    {{ u.trialEnds ? `ends ${formatDate(u.trialEnds, { month: 'short', day: 'numeric' })}` : formatDate(u.joined) }}
                                </div>
                            </div>
                        </Link>
                    </li>
                </ul>
                <div v-if="!rows.length" class="px-6 py-14 text-center">
                    <p class="font-medium">{{ filters.q ? `No users match “${filters.q}”` : 'Nobody here right now' }}</p>
                    <button type="button" class="btn-secondary mt-4" @click="clear">Show all users</button>
                </div>
            </div>
            <Pagination v-if="users.last_page > 1" :page="users" noun="users" />
        </section>
        <AdminActionDialog v-model="action" />
    </AdminLayout>
</template>
