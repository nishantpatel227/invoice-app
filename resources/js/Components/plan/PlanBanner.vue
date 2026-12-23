<script setup lang="ts">
// A failed subscription payment (until the card is fixed), days left on the trial, and a one-time note once the
// trial has ended. Dismissing the countdown hides it until tomorrow; the "trial ended" note goes for good
// (both per team, in this browser). The payment one can't be dismissed.
import { useCan } from '@/lib/can';
import { formatDate, today } from '@/lib/dates';
import { daysLeft } from '@/lib/plan';
import { plural } from '@/lib/utils';
import { pricing } from '@/routes';
import billingRoutes from '@/routes/billing';
import { Link, usePage } from '@inertiajs/vue3';
import { CircleAlert, Clock, Info, X } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

const page = usePage();
const can = useCan();
const plan = computed(() => page.props.auth.plan);
const teamId = computed(() => page.props.auth.team?.id);

const left = computed(() => daysLeft(plan.value?.trialEndsAt));
const countdownKey = computed(() => `involeaf-trial-banner-${teamId.value}`);
const endedKey = computed(() => `involeaf-trial-ended-${teamId.value}`);

const hiddenToday = ref(false);
const endedSeen = ref(true);
onMounted(() => {
    hiddenToday.value = localStorage.getItem(countdownKey.value) === today();
    endedSeen.value = localStorage.getItem(endedKey.value) === '1';
});

const showCountdown = computed(() => plan.value?.onTrial && !hiddenToday.value);
const showEnded = computed(() => !!plan.value?.trialEndedAt && !endedSeen.value);

function hideCountdown() {
    localStorage.setItem(countdownKey.value, today());
    hiddenToday.value = true;
}
function hideEnded() {
    localStorage.setItem(endedKey.value, '1');
    endedSeen.value = true;
}
</script>

<template>
    <div
        v-if="plan?.pastDue"
        class="flex items-center gap-3 border-b border-destructive/30 bg-destructive/10 px-4 py-2.5 text-sm lg:px-6"
        role="alert"
        data-test="payment-failed"
    >
        <CircleAlert class="ic shrink-0 text-destructive" />
        <span class="flex-1">
            Your last payment for the paid plan didn’t go through.
            <Link v-if="can.manageTeam" :href="billingRoutes.show().url" class="font-medium underline underline-offset-2">Update your card</Link>
            <template v-else>Ask the team owner to update the card.</template>
        </span>
    </div>
    <div
        v-else-if="showCountdown && plan"
        class="flex items-center gap-3 border-b border-border bg-primary-soft px-4 py-2.5 text-sm text-primary-soft-foreground lg:px-6"
        data-test="trial-banner"
    >
        <Clock class="ic shrink-0" />
        <span class="flex-1">
            <template v-if="left > 0">
                <strong class="font-semibold">{{ plural(left, 'day') }} left</strong> in your free trial of the paid plan (ends
                {{ formatDate(plan.trialEndsAt, { month: 'short', day: 'numeric' }) }}).
            </template>
            <template v-else><strong class="font-semibold">Your free trial of the paid plan ends today.</strong></template>
            <Link v-if="can.manageTeam" :href="billingRoutes.show().url" class="font-medium underline underline-offset-2">Upgrade</Link>
        </span>
        <button type="button" class="btn-icon h-7 w-7 text-current" aria-label="Hide until tomorrow" @click="hideCountdown">
            <X class="ic" />
        </button>
    </div>
    <div
        v-else-if="showEnded && plan"
        class="flex items-center gap-3 border-b border-border bg-muted px-4 py-2.5 text-sm lg:px-6"
        role="status"
        data-test="trial-ended"
    >
        <Info class="ic shrink-0 text-muted-foreground" />
        <span class="flex-1">
            Your trial ended on {{ formatDate(plan.trialEndedAt) }}. You’re on the free plan: unlimited invoices and PDFs, and everything you made is
            still here.
            <Link v-if="can.manageTeam" :href="pricing().url" class="font-medium underline underline-offset-2">Upgrade</Link>
        </span>
        <button type="button" class="btn-icon h-7 w-7" aria-label="Dismiss" @click="hideEnded"><X class="ic" /></button>
    </div>
</template>
