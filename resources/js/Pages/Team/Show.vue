<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Building2, Clock, LogOut, Mail, RotateCw, Send, ShieldCheck, Trash2, UserPlus, UsersRound, X } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Avatar from '@/Components/ui/Avatar.vue';
import Field from '@/Components/ui/Field.vue';
import SelectField from '@/Components/ui/SelectField.vue';
import Modal from '@/Components/ui/Modal.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import type { Role } from '@/types';
import { roleLabels } from '@/lib/can';
import { formatDate } from '@/lib/dates';
import teamInvitationsRoutes from '@/routes/team-invitations';
import teamMembersRoutes from '@/routes/team-members';
import teamRoutes from '@/routes/team';

interface Member {
    id: number;
    name: string;
    email: string;
    role: Role;
    is_you: boolean;
}
interface Invitation {
    id: number;
    email: string;
    role: Role;
    created_at: string;
}

const props = defineProps<{
    team: { id: number; name: string; personal_team: boolean };
    members: Member[];
    invitations: Invitation[];
    roles: { key: Role; label: string; description: string }[];
    assignableRoles: Role[];
    canManage?: boolean;
    canDelete?: boolean;
}>();

const nameForm = useForm({ name: props.team.name });
const invite = useForm({ email: '', role: 'accountant' });
function sendInvite() {
    invite.post(teamInvitationsRoutes.store().url, { preserveScroll: true, onSuccess: () => invite.reset('email') });
}

const busy = ref<number | null>(null);
function setRole(member: Member, role: string) {
    busy.value = member.id;
    router.put(teamMembersRoutes.update(member.id).url, { role }, { preserveScroll: true, onFinish: () => (busy.value = null) });
}
const resend = (inv: Invitation) => router.post(teamInvitationsRoutes.resend(inv.id).url, {}, { preserveScroll: true });
const cancel = (inv: Invitation) => router.delete(teamInvitationsRoutes.destroy(inv.id).url, { preserveScroll: true });

// Removing someone, or leaving, always asks first
const removing = ref<Member | null>(null);
const removingOpen = computed({ get: () => !!removing.value, set: (v) => !v && (removing.value = null) });
function remove() {
    const m = removing.value;
    if (!m) return;
    busy.value = m.id;
    router.delete(teamMembersRoutes.destroy(m.id).url, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = null;
            removing.value = null;
        },
    });
}

const deleting = ref(false);
const del = useForm({ name: '' });
const deleteTeam = () => del.delete(teamRoutes.destroy().url);

const myRole = computed(() => props.members.find((m) => m.is_you)?.role);
const roleText = (key: string) => props.roles.find((r) => r.key === key)?.description;
</script>

<template>
    <AuthenticatedLayout
        title="Team"
        :crumbs="[{ label: 'Account' }]"
        :subtitle="canManage ? 'Invite your accountant or a teammate to work on your invoices.' : `People who work on ${team.name}’s invoices.`"
    >
        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
            <div class="grid gap-5">
                <!-- Name -->
                <section class="panel rise" style="--i: 1" aria-labelledby="h-team">
                    <h3 id="h-team" class="flex items-center gap-2 text-lg font-semibold">
                        <Building2 class="h-5 w-5 text-muted-foreground" />{{ canManage ? 'Team name' : team.name }}
                    </h3>
                    <p class="mb-4 text-sm text-muted-foreground">
                        {{
                            !canManage
                                ? `You’re ${myRole === 'accountant' ? 'an accountant' : 'a viewer'} on this team.`
                                : team.personal_team
                                  ? 'Your own team. Its invoices and clients are the ones you’ve always had.'
                                  : 'A separate set of invoices and clients.'
                        }}
                    </p>
                    <form
                        v-if="canManage"
                        class="flex flex-wrap items-start gap-3"
                        @submit.prevent="nameForm.put(teamRoutes.update().url, { preserveScroll: true })"
                    >
                        <Field :error="nameForm.errors.name" class="min-w-0 flex-1 basis-60"
                            ><input v-model="nameForm.name" class="field" aria-label="Team name" required autocomplete="organization"
                        /></Field>
                        <button type="submit" class="btn-primary" :disabled="nameForm.processing || !nameForm.isDirty">Save</button>
                    </form>
                </section>

                <!-- People -->
                <section class="panel rise p-0" style="--i: 2" aria-labelledby="h-people">
                    <div class="flex items-center justify-between gap-3 px-5 pt-5 pb-3">
                        <h3 id="h-people" class="flex items-center gap-2 text-lg font-semibold">
                            <UsersRound class="h-5 w-5 text-muted-foreground" />People
                            <span class="text-sm font-normal text-muted-foreground">{{ members.length }}</span>
                        </h3>
                    </div>
                    <ul class="divide-y divide-border border-t border-border">
                        <li
                            v-for="m in members"
                            :key="m.id"
                            class="flex flex-wrap items-center gap-3 px-5 py-3.5"
                            :class="busy === m.id && 'opacity-60'"
                        >
                            <Avatar :name="m.name" />
                            <div class="min-w-40 flex-1">
                                <div class="truncate text-sm font-medium">
                                    {{ m.name }} <span v-if="m.is_you" class="font-normal text-muted-foreground">(you)</span>
                                </div>
                                <div class="truncate text-xs text-muted-foreground">{{ m.email }}</div>
                            </div>
                            <SelectField
                                v-if="canManage && m.role !== 'owner'"
                                :model-value="m.role"
                                class="w-36"
                                :aria-label="`Role for ${m.name}`"
                                :disabled="busy === m.id"
                                @update:model-value="setRole(m, $event)"
                            >
                                <option v-for="r in assignableRoles" :key="r" :value="r">{{ roleLabels[r] }}</option>
                            </SelectField>
                            <span v-else class="badge" :class="m.role === 'owner' ? 'b-sent' : 'b-draft'">{{ roleLabels[m.role] }}</span>
                            <button
                                v-if="canManage && m.role !== 'owner'"
                                type="button"
                                class="btn-icon h-8 w-8 text-muted-foreground hover:text-destructive"
                                :aria-label="`Remove ${m.name}`"
                                @click="removing = m"
                            >
                                <X class="ic" />
                            </button>
                            <button v-else-if="m.is_you && m.role !== 'owner'" type="button" class="btn-secondary btn-sm" @click="removing = m">
                                <LogOut class="ic" />Leave
                            </button>
                        </li>
                    </ul>
                </section>

                <!-- Invite -->
                <section v-if="canManage" class="panel rise" style="--i: 3" aria-labelledby="h-invite">
                    <h3 id="h-invite" class="flex items-center gap-2 text-lg font-semibold">
                        <UserPlus class="h-5 w-5 text-muted-foreground" />Invite someone
                    </h3>
                    <p class="mb-4 text-sm text-muted-foreground">They get an email with a link to join. It works for 7 days.</p>
                    <form class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_160px_auto] sm:items-start" @submit.prevent="sendInvite">
                        <Field :error="invite.errors.email"
                            ><input
                                v-model="invite.email"
                                type="email"
                                class="field"
                                placeholder="name@example.com"
                                aria-label="Email"
                                autocomplete="off"
                                required
                        /></Field>
                        <Field :error="invite.errors.role">
                            <SelectField v-model="invite.role" aria-label="Role"
                                ><option v-for="r in assignableRoles" :key="r" :value="r">{{ roleLabels[r] }}</option></SelectField
                            >
                        </Field>
                        <button type="submit" class="btn-primary" :disabled="invite.processing"><Send class="ic" />Send invite</button>
                    </form>
                    <p class="hint mt-2">{{ roleText(invite.role) }}</p>

                    <template v-if="invitations.length">
                        <h4 class="mt-6 mb-2 text-sm font-medium">Waiting to join</h4>
                        <ul class="divide-y divide-border rounded-xl border border-border">
                            <li v-for="inv in invitations" :key="inv.id" class="flex flex-wrap items-center gap-3 px-4 py-3">
                                <span class="grid h-9 w-9 place-items-center rounded-full bg-muted text-muted-foreground"><Mail class="ic" /></span>
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-medium">{{ inv.email }}</div>
                                    <div class="flex items-center gap-1 text-xs text-muted-foreground">
                                        <Clock class="h-3 w-3" />Invited {{ formatDate(inv.created_at.slice(0, 10)) }} as
                                        {{ roleLabels[inv.role].toLowerCase() }}
                                    </div>
                                </div>
                                <button type="button" class="btn-secondary btn-sm" @click="resend(inv)"><RotateCw class="ic" />Resend</button>
                                <button
                                    type="button"
                                    class="btn-icon h-8 w-8 text-muted-foreground hover:text-destructive"
                                    :aria-label="`Cancel invitation for ${inv.email}`"
                                    @click="cancel(inv)"
                                >
                                    <X class="ic" />
                                </button>
                            </li>
                        </ul>
                    </template>
                </section>

                <!-- Delete -->
                <section v-if="canDelete" class="panel rise border-destructive/30" style="--i: 4" aria-labelledby="h-del-team">
                    <h3 id="h-del-team" class="flex items-center gap-2 text-lg font-semibold text-destructive">
                        <Trash2 class="h-5 w-5" />Delete team
                    </h3>
                    <p class="mt-1 mb-4 text-sm text-muted-foreground">
                        Removes {{ team.name }} with all its invoices and clients, for everyone on it.
                    </p>
                    <button type="button" class="btn-danger" @click="deleting = true">Delete team</button>
                </section>
            </div>

            <!-- Roles -->
            <aside class="panel rise" style="--i: 2" aria-labelledby="h-roles">
                <h3 id="h-roles" class="flex items-center gap-2 font-semibold">
                    <ShieldCheck class="h-5 w-5 text-muted-foreground" />What each role can do
                </h3>
                <dl class="mt-3 grid gap-3 text-sm">
                    <div v-for="r in roles" :key="r.key">
                        <dt class="font-medium">{{ r.label }}</dt>
                        <dd class="text-muted-foreground">{{ r.description }}</dd>
                    </div>
                </dl>
            </aside>
        </div>

        <ConfirmDialog
            v-model:open="removingOpen"
            :title="removing?.is_you ? `Leave ${team.name}?` : `Remove ${removing?.name}?`"
            :description="
                removing?.is_you
                    ? 'You’ll lose access to its invoices and clients until the owner invites you again.'
                    : `They’ll lose access to ${team.name}’s invoices and clients. Invoices they made stay.`
            "
            :confirm-label="removing?.is_you ? 'Leave team' : 'Remove'"
            :busy="busy !== null"
            @confirm="remove"
        />

        <Modal
            v-model:open="deleting"
            :title="`Delete ${team.name}?`"
            description="Its invoices and clients are removed for good, for everyone. Type the team name to confirm."
        >
            <form class="grid gap-4" @submit.prevent="deleteTeam">
                <Field label="Team name" for="del-team" :error="del.errors.name"
                    ><input id="del-team" v-model="del.name" class="field" autocomplete="off" :placeholder="team.name"
                /></Field>
                <div class="flex justify-end gap-3">
                    <button type="button" class="btn-secondary" @click="deleting = false">Cancel</button
                    ><button type="submit" class="btn-danger" :disabled="del.processing || del.name !== team.name">Delete team</button>
                </div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
