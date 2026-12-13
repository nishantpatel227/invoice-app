<script setup lang="ts">
// Opened when someone on the free plan uses a paid feature (lib/plan.ts openUpgrade, or the server's `upgrade` flash).
import Modal from '@/Components/ui/Modal.vue';
import { useCan } from '@/lib/can';
import { formatMoney } from '@/lib/money';
import { startTrial, startingTrial, upgradeFor, yearlySaving } from '@/lib/plan';
import { pricing } from '@/routes';
import type { Feature } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import { Check, Sparkles } from 'lucide-vue-next';
import { computed, onUnmounted } from 'vue';

const page = usePage();
const can = useCan();
const paid = computed(() => page.props.paidPlan);
const plan = computed(() => page.props.auth.plan);

const open = computed({
    get: () => upgradeFor.value !== null && paid.value !== null,
    set: (v) => {
        if (!v) upgradeFor.value = null;
    },
});
const feature = computed(() => (upgradeFor.value && paid.value ? paid.value.features[upgradeFor.value] : null));
const others = computed(() =>
    paid.value ? (Object.entries(paid.value.features) as [Feature, { label: string }][]).filter(([key]) => key !== upgradeFor.value) : [],
);
const price = computed(() => (paid.value ? formatMoney(paid.value.prices.monthly, paid.value.currency) : ''));
const saving = computed(() => (paid.value ? yearlySaving(paid.value.prices.monthly, paid.value.prices.yearly) : 0));

// Close when a new visit starts (not on 'navigate': the server's redirect that opens the dialog is a navigation too)
const off = router.on('start', () => (upgradeFor.value = null));
onUnmounted(off);
</script>

<template>
    <Modal v-model:open="open" :title="feature ? `${feature.label}: part of the paid plan` : ''" :description="feature?.description">
        <div v-if="paid && feature" class="grid gap-4">
            <div class="rounded-xl bg-primary-soft p-4 text-primary-soft-foreground">
                <div class="flex items-center gap-2 font-semibold"><Sparkles class="ic" />Paid plan</div>
                <p class="mt-1 text-sm">
                    <span class="text-lg font-semibold">{{ price }}</span> a month, or {{ formatMoney(paid.prices.yearly, paid.currency) }} a year
                    (save {{ saving }}%). Up to {{ paid.seats }} people.
                </p>
            </div>
            <div>
                <p class="text-sm font-medium">Also included</p>
                <ul class="mt-2 grid gap-1.5 text-sm text-muted-foreground sm:grid-cols-2">
                    <li v-for="[key, f] in others" :key="key" class="flex items-center gap-2">
                        <Check class="h-4 w-4 shrink-0 text-primary" />{{ f.label }}
                    </li>
                </ul>
            </div>
            <p class="text-sm text-muted-foreground">
                <template v-if="can.manageTeam && plan?.canStartTrial"
                    >Try all of it free for {{ plan.trialDays }} days, no card needed. Afterwards you’re back on the free plan unless you upgrade.
                </template>
                Unlimited invoices and PDFs stay free. Nothing you’ve made is ever deleted.
            </p>
            <div class="flex flex-wrap justify-end gap-2">
                <template v-if="can.manageTeam && plan?.canStartTrial">
                    <Link :href="pricing().url" class="btn-secondary">See plans</Link>
                    <button type="button" class="btn-primary" :disabled="startingTrial" data-test="start-trial" @click="startTrial">
                        Start {{ plan.trialDays }}-day free trial
                    </button>
                </template>
                <template v-else-if="can.manageTeam">
                    <button type="button" class="btn-secondary" data-test="upgrade-not-now" @click="open = false">Not now</button>
                    <Link :href="pricing().url" class="btn-primary">See plans</Link>
                </template>
                <template v-else>
                    <p class="mr-auto self-center text-sm text-muted-foreground">Ask the team owner to upgrade.</p>
                    <button type="button" class="btn-primary" @click="open = false">OK</button>
                </template>
            </div>
        </div>
    </Modal>
</template>
