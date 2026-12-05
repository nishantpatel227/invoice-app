<script setup lang="ts">
// The open team, with a menu to switch teams, open team settings or start a new team.
import { computed, ref } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    DropdownMenuRoot,
    DropdownMenuTrigger,
    DropdownMenuPortal,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuLabel,
} from 'reka-ui';
import { Check, ChevronsUpDown, Plus, Settings } from 'lucide-vue-next';
import Modal from '@/Components/ui/Modal.vue';
import Field from '@/Components/ui/Field.vue';
import { initials } from '@/lib/utils';
import { roleLabels } from '@/lib/can';
import currentTeamRoutes from '@/routes/current-team';
import teamRoutes from '@/routes/team';
import teamsRoutes from '@/routes/teams';

defineProps({ rail: Boolean });

const page = usePage();
const team = computed(() => page.props.auth.team);
const teams = computed(() => page.props.auth.teams ?? []);

function switchTo(t: { id: number }) {
    if (t.id === team.value?.id) return;
    router.put(currentTeamRoutes.update().url, { team_id: t.id });
}

const creating = ref(false);
const form = useForm({ name: '' });
function create() {
    form.post(teamsRoutes.store().url, {
        onSuccess: () => {
            creating.value = false;
            form.reset();
        },
    });
}
</script>

<template>
    <DropdownMenuRoot v-if="team">
        <DropdownMenuTrigger
            class="flex w-full items-center gap-2.5 rounded-lg border border-border p-2 text-left transition-colors hover:bg-muted"
            :class="rail && 'justify-center border-transparent'"
            :title="rail ? team.name : undefined"
            aria-label="Switch team"
        >
            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-md bg-primary text-xs font-semibold text-primary-foreground">{{
                initials(team.name)
            }}</span>
            <template v-if="!rail">
                <span class="min-w-0 flex-1 leading-tight">
                    <span class="block truncate text-sm font-medium">{{ team.name }}</span>
                    <span class="block truncate text-xs text-muted-foreground">{{ roleLabels[team.role] }}</span>
                </span>
                <ChevronsUpDown class="ic text-muted-foreground" />
            </template>
        </DropdownMenuTrigger>
        <DropdownMenuPortal>
            <DropdownMenuContent side="bottom" align="start" :side-offset="6" class="menu pop w-64">
                <DropdownMenuLabel class="px-2 py-1.5 text-xs font-medium text-muted-foreground">Teams</DropdownMenuLabel>
                <DropdownMenuItem v-for="t in teams" :key="t.id" class="menu-i" @select="switchTo(t)">
                    <span class="grid h-6 w-6 shrink-0 place-items-center rounded-md bg-muted text-[11px] font-semibold">{{ initials(t.name) }}</span>
                    <span class="min-w-0 flex-1"
                        ><span class="block truncate">{{ t.name }}</span
                        ><span class="block text-xs text-muted-foreground">{{ roleLabels[t.role] }}</span></span
                    >
                    <Check v-if="t.id === team.id" class="ic text-primary" />
                </DropdownMenuItem>
                <DropdownMenuSeparator class="my-1 h-px bg-border" />
                <DropdownMenuItem as-child
                    ><Link :href="teamRoutes.show().url" class="menu-i"
                        ><Settings class="ic text-muted-foreground" />Team &amp; people</Link
                    ></DropdownMenuItem
                >
                <DropdownMenuItem class="menu-i" @select="creating = true"><Plus class="ic text-muted-foreground" />New team</DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>

    <Modal
        v-model:open="creating"
        title="New team"
        description="A separate set of invoices and clients, for another business or a client you bill through a partner. You’ll be its owner."
        size="max-w-md"
    >
        <form class="grid gap-4" @submit.prevent="create">
            <Field label="Team name" for="team-name" :error="form.errors.name">
                <input
                    id="team-name"
                    v-model="form.name"
                    class="field"
                    autocomplete="organization"
                    placeholder="e.g. Martin & Co. Studio"
                    required
                    autofocus
                />
            </Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="creating = false">Cancel</button>
                <button type="submit" class="btn-primary" :disabled="form.processing">Create team</button>
            </div>
        </form>
    </Modal>
</template>
