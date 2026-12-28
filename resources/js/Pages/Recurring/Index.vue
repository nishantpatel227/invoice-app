<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { DropdownMenuRoot, DropdownMenuTrigger, DropdownMenuPortal, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator } from 'reka-ui';
import { Ellipsis, Mail, Pause, Pencil, Play, Repeat, Trash2, Zap, CalendarClock } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import RecurringModal from '@/Components/documents/RecurringModal.vue';
import { formatMoney } from '@/lib/money';
import { formatDate } from '@/lib/dates';
import { useCan } from '@/lib/can';
import invoicesRoutes from '@/routes/invoices';
import recurringRoutes from '@/routes/recurring';
import type { RecurringSchedule } from '@/types';

interface Profile extends RecurringSchedule {
    client: string | null;
    invoices_created: number;
    last_invoice: { id: number; invoice_number: string } | null;
    amount: number;
    currency: string | null;
}

const can = useCan();
const props = defineProps<{ profiles: Profile[]; frequencies: Record<string, string> }>();

const active = computed(() => props.profiles.filter((p) => p.is_active));
const perMonth: Record<string, number> = { week: 52 / 12, month: 1, quarter: 1 / 3, year: 1 / 12 };
const monthly = computed(() => active.value.reduce((s, p) => s + p.amount * (perMonth[p.frequency] ?? 1), 0));

const editing = ref<Profile | null>(null);
const editOpen = computed({ get: () => !!editing.value, set: (v) => !v && (editing.value = null) });
const deleting = ref<Profile | null>(null);
const deleteOpen = computed({ get: () => !!deleting.value, set: (v) => !v && (deleting.value = null) });
const toggle = (p: Profile) => router.post(recurringRoutes.toggle(p.id).url, {}, { preserveScroll: true });
const runNow = (p: Profile) => router.post(recurringRoutes.run(p.id).url);
const remove = () =>
    deleting.value &&
    router.delete(recurringRoutes.destroy(deleting.value.id).url, { preserveScroll: true, onFinish: () => (deleting.value = null) });
</script>

<template>
    <AuthenticatedLayout title="Recurring invoices" subtitle="Invoices made for you on a schedule: retainers, hosting, subscriptions.">
        <EmptyState
            v-if="!profiles.length"
            :icon="Repeat"
            title="Nothing repeats yet"
            description="Open an invoice you send regularly and choose Make recurring from its menu. A copy is made on each date."
            class="rise"
            style="--i: 1"
        >
            <Link :href="invoicesRoutes.index().url" class="btn-primary">Go to invoices</Link>
        </EmptyState>

        <template v-else>
            <div class="rise mb-6 grid grid-cols-2 gap-3 md:gap-4 lg:grid-cols-3" style="--i: 1">
                <div class="panel">
                    <div class="tile-top">
                        Active schedules<span class="tile-ic"><Repeat aria-hidden="true" /></span>
                    </div>
                    <div class="num tile-num">{{ active.length }}</div>
                </div>
                <div class="panel">
                    <div class="tile-top">
                        About a month’s worth<span class="tile-ic"><CalendarClock aria-hidden="true" /></span>
                    </div>
                    <div class="num tile-num">{{ formatMoney(monthly, profiles[0]?.currency) }}</div>
                </div>
            </div>

            <section class="panel rise p-0" style="--i: 2">
                <ul>
                    <li v-for="p in profiles" :key="p.id" class="flex flex-wrap items-center gap-4 px-4 py-4" :class="!p.is_active && 'opacity-70'">
                        <span
                            class="grid h-10 w-10 shrink-0 place-items-center rounded-md"
                            :class="p.is_active ? 'bg-primary-soft text-primary' : 'bg-muted text-muted-foreground'"
                            ><Repeat class="ic-md"
                        /></span>
                        <div class="min-w-0 flex-1 basis-1/2 sm:basis-48">
                            <div class="font-medium">{{ p.name || p.client }}</div>
                            <div class="text-sm text-muted-foreground">
                                <template v-if="p.name">{{ p.client }} · </template>{{ frequencies[p.frequency] }}
                                <span v-if="p.auto_send" class="ml-1 inline-flex items-center gap-1 text-xs"
                                    ><Mail class="h-3 w-3" />emailed automatically</span
                                >
                            </div>
                        </div>
                        <div class="text-sm max-sm:order-2 max-sm:flex-1 max-sm:basis-[55%] sm:w-40">
                            <div v-if="p.is_active" class="font-medium">Next {{ formatDate(p.next_run_on) }}</div>
                            <div v-else class="font-medium text-muted-foreground">Paused</div>
                            <div class="text-xs text-muted-foreground">
                                {{ p.invoices_created }} made<template v-if="p.last_invoice">
                                    · last
                                    <Link :href="invoicesRoutes.show(p.last_invoice.id).url" class="text-primary underline">{{
                                        p.last_invoice.invoice_number
                                    }}</Link></template
                                >
                            </div>
                        </div>
                        <div class="num text-right font-semibold max-sm:order-2 sm:w-28">{{ formatMoney(p.amount, p.currency) }}</div>
                        <DropdownMenuRoot v-if="can.edit">
                            <DropdownMenuTrigger class="btn-icon h-8 w-8" :aria-label="`Actions for ${p.name || p.client}`"
                                ><Ellipsis class="ic"
                            /></DropdownMenuTrigger>
                            <DropdownMenuPortal>
                                <DropdownMenuContent align="end" :side-offset="4" class="menu pop w-52">
                                    <DropdownMenuItem class="menu-i" @select="editing = p"
                                        ><Pencil class="ic text-muted-foreground" />Change schedule</DropdownMenuItem
                                    >
                                    <DropdownMenuItem v-if="p.is_active" class="menu-i" @select="runNow(p)"
                                        ><Zap class="ic text-muted-foreground" />Make the next one now</DropdownMenuItem
                                    >
                                    <DropdownMenuItem class="menu-i" @select="toggle(p)"
                                        ><component :is="p.is_active ? Pause : Play" class="ic text-muted-foreground" />{{
                                            p.is_active ? 'Pause' : 'Resume'
                                        }}</DropdownMenuItem
                                    >
                                    <DropdownMenuSeparator class="my-1 h-px bg-border" />
                                    <DropdownMenuItem class="menu-i text-destructive" @select="deleting = p"
                                        ><Trash2 class="ic" />Delete schedule</DropdownMenuItem
                                    >
                                </DropdownMenuContent>
                            </DropdownMenuPortal>
                        </DropdownMenuRoot>
                    </li>
                </ul>
            </section>
            <p class="mt-3 text-xs text-muted-foreground">
                Invoices are made each morning. To change the lines, edit the invoice the schedule was made from and make it recurring again.
            </p>
        </template>

        <RecurringModal v-model:open="editOpen" :profile="editing" :frequencies="frequencies" />
        <ConfirmDialog
            v-model:open="deleteOpen"
            title="Delete this schedule?"
            description="No more invoices will be made. Invoices it already made are kept."
            confirm-label="Delete schedule"
            @confirm="remove"
        />
    </AuthenticatedLayout>
</template>
