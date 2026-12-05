<script setup lang="ts">
// Recent sign-ins and failed attempts on this account, newest first.
import { computed, ref, type Component } from 'vue';
import { CircleAlert, CircleCheck, Lock, ScrollText, ShieldAlert } from 'lucide-vue-next';
import type { LoginEvent } from '@/types/account';
import { formatDateTime, timeAgo } from '@/lib/dates';

const props = defineProps<{ events: LoginEvent[] }>();

const all = ref(false);
const shown = computed(() => (all.value ? props.events : props.events.slice(0, 8)));
const failedRecently = computed(
    () => props.events.filter((e) => e.event !== 'signed_in' && Date.now() - new Date(e.at).getTime() < 7 * 86400000).length,
);

const meta: Record<string, { label: string; icon: Component; tone: string }> = {
    signed_in: { label: 'Signed in', icon: CircleCheck, tone: 'text-(--paid-fg)' },
    failed: { label: 'Wrong password', icon: CircleAlert, tone: 'text-(--overdue-fg)' },
    locked_out: { label: 'Locked out after too many tries', icon: Lock, tone: 'text-(--overdue-fg)' },
    two_factor_failed: { label: 'Wrong two-factor code', icon: ShieldAlert, tone: 'text-(--overdue-fg)' },
};
const methods: Record<string, string> = { password: 'password', passkey: 'passkey', google: 'Google', microsoft: 'Microsoft' };
</script>

<template>
    <div class="rounded-xl border border-border p-4">
        <div class="flex items-start gap-4">
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-muted text-muted-foreground"><ScrollText class="h-5 w-5" /></span>
            <div class="min-w-0 flex-1">
                <div class="font-medium">Sign-in history</div>
                <p class="text-sm text-muted-foreground">
                    <template v-if="failedRecently"
                        >{{ failedRecently }} failed {{ failedRecently === 1 ? 'attempt' : 'attempts' }} in the last week. If that wasn’t you, change
                        your password.</template
                    >
                    <template v-else>Every sign-in and failed attempt, kept for 180 days.</template>
                </p>
            </div>
        </div>
        <ul v-if="events.length" class="mt-4 divide-y divide-border rounded-lg border border-border text-sm">
            <li v-for="e in shown" :key="e.id" class="flex items-center gap-3 px-4 py-2.5">
                <component :is="meta[e.event]?.icon ?? CircleAlert" class="h-4 w-4 shrink-0" :class="meta[e.event]?.tone" />
                <div class="min-w-0 flex-1">
                    <div>
                        {{ meta[e.event]?.label ?? e.event
                        }}<span v-if="e.event === 'signed_in' && e.method && methods[e.method]" class="text-muted-foreground">
                            with {{ e.method && methods[e.method] }}</span
                        >
                    </div>
                    <div class="truncate text-xs text-muted-foreground">{{ e.device.label }} · {{ e.ip }}</div>
                </div>
                <time class="shrink-0 text-xs text-muted-foreground" :datetime="e.at" :title="formatDateTime(e.at)">{{ timeAgo(e.at) }}</time>
            </li>
        </ul>
        <p v-else class="mt-3 text-sm text-muted-foreground">Nothing yet. Your next sign-in will show here.</p>
        <button v-if="events.length > 8" type="button" class="mt-3 text-sm font-medium text-primary hover:underline" @click="all = !all">
            {{ all ? 'Show fewer' : `Show all ${events.length}` }}
        </button>
    </div>
</template>
