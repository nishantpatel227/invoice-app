<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { Download, KeyRound, Link2, Shield, Trash2 } from 'lucide-vue-next';
import TwoFactorCard from '@/Components/profile/TwoFactorCard.vue';
import PasskeysCard from '@/Components/profile/PasskeysCard.vue';
import DevicesCard from '@/Components/profile/DevicesCard.vue';
import SignInHistory from '@/Components/profile/SignInHistory.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Field from '@/Components/ui/Field.vue';
import Modal from '@/Components/ui/Modal.vue';
import type { LoginEvent, Passkey, SocialAccount, SocialProvider, UserDevice } from '@/types/account';
import { toast } from '@/lib/toast';
import profileRoutes from '@/routes/profile';
import socialRoutes from '@/routes/social';
import userPasswordRoutes from '@/routes/user-password';

defineProps<{
    mustVerifyEmail?: boolean;
    status?: string | null;
    twoFactor: { enabled: boolean; pending: boolean };
    passkeys: Passkey[];
    socialAccounts: SocialAccount[];
    socialProviders: SocialProvider[];
    devices: UserDevice[];
    signIns: LoginEvent[];
}>();

const user = usePage().props.auth.user!;
const profile = useForm({ name: user.name, email: user.email });
const password = useForm({ current_password: '', password: '', password_confirmation: '' });
const del = useForm({ password: '' });
const deleting = ref(false);
const changing = ref(false);

async function openPassword() {
    changing.value = true;
    await nextTick();
    document.getElementById('pw-cur')?.focus();
}
function closePassword() {
    password.reset();
    password.clearErrors();
    changing.value = false;
}

function savePassword() {
    password.put(userPasswordRoutes.update().url, {
        errorBag: 'updatePassword',
        preserveScroll: true,
        onSuccess: () => {
            closePassword();
            toast('Password changed.');
        },
        onError: () => password.reset('password', 'password_confirmation'),
    });
}
function deleteAccount() {
    del.delete(profileRoutes.destroy().url, { preserveScroll: true, onFinish: () => del.reset() });
}
</script>

<template>
    <AuthenticatedLayout title="Profile" :crumbs="[{ label: 'Account' }]" subtitle="Your name, email, password and security.">
        <div class="grid max-w-3xl gap-stack [&>*]:min-w-0">
            <section class="panel rise" style="--i: 1" aria-labelledby="h-prof">
                <h2 id="h-prof" class="text-lg font-semibold">Profile</h2>
                <p class="mb-4 text-sm text-muted-foreground">Your name appears as “From” on new invoices.</p>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="profile.patch(profileRoutes.update().url, { preserveScroll: true })">
                    <Field label="Name or business name" for="p-name" :error="profile.errors.name"
                        ><input id="p-name" v-model="profile.name" class="field" required autocomplete="name"
                    /></Field>
                    <Field
                        label="Email"
                        for="p-email"
                        :error="profile.errors.email"
                        :hint="
                            mustVerifyEmail && !user.email_verified_at
                                ? 'Not verified yet. Check your inbox for the link.'
                                : 'Changing it means verifying the new address.'
                        "
                        ><input id="p-email" v-model="profile.email" type="email" class="field" required autocomplete="username"
                    /></Field>
                    <div class="sm:col-span-2">
                        <button type="submit" class="btn-primary" :disabled="profile.processing || !profile.isDirty">Save changes</button>
                    </div>
                </form>
            </section>

            <section class="panel rise" style="--i: 2" aria-labelledby="h-pw">
                <h2 id="h-pw" class="flex items-center gap-2 text-lg font-semibold"><KeyRound class="ic-md text-muted-foreground" />Password</h2>
                <p class="mb-4 text-sm text-muted-foreground">Use a long password you don’t use anywhere else.</p>
                <button v-if="!changing" type="button" class="btn-secondary" @click="openPassword">Change password</button>
                <form v-else class="grid gap-4 sm:grid-cols-2" @submit.prevent="savePassword">
                    <Field label="Current password" for="pw-cur" :error="password.errors.current_password" class="sm:col-span-2"
                        ><input
                            id="pw-cur"
                            v-model="password.current_password"
                            type="password"
                            class="field sm:max-w-[calc(50%-8px)]"
                            autocomplete="current-password"
                    /></Field>
                    <Field label="New password" for="pw-new" :error="password.errors.password"
                        ><input id="pw-new" v-model="password.password" type="password" class="field" autocomplete="new-password"
                    /></Field>
                    <Field label="Confirm new password" for="pw-conf" :error="password.errors.password_confirmation"
                        ><input id="pw-conf" v-model="password.password_confirmation" type="password" class="field" autocomplete="new-password"
                    /></Field>
                    <div class="flex gap-3 sm:col-span-2">
                        <button type="submit" class="btn-primary" :disabled="password.processing">Change password</button>
                        <button type="button" class="btn-secondary" @click="closePassword">Cancel</button>
                    </div>
                </form>
            </section>

            <section id="security" class="panel rise scroll-mt-6" style="--i: 3" aria-labelledby="h-sec">
                <h2 id="h-sec" class="flex items-center gap-2 text-lg font-semibold">
                    <Shield class="ic-md text-muted-foreground" />Security &amp; sessions
                </h2>
                <p class="mt-1 mb-4 text-sm text-muted-foreground">Extra protection for your account and your clients' details.</p>
                <div class="grid gap-3 [&>*]:min-w-0">
                    <TwoFactorCard :enabled="twoFactor.enabled" :pending="twoFactor.pending" />
                    <PasskeysCard :passkeys="passkeys" />
                    <div v-if="socialProviders.length || socialAccounts.length" class="well p-4">
                        <div class="flex items-start gap-4">
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-md bg-card text-muted-foreground"
                                ><Link2 class="ic-md"
                            /></span>
                            <div class="min-w-0 flex-1">
                                <div class="font-medium">Connected accounts</div>
                                <p class="text-sm text-muted-foreground">Sign in with Google or Microsoft.</p>
                            </div>
                        </div>
                        <ul class="mt-4 rounded-md bg-card text-sm">
                            <li v-for="p in socialProviders" :key="p.key" class="flex items-center justify-between gap-3 px-4 py-3">
                                <span
                                    ><b class="font-medium">{{ p.label }}</b>
                                    <span v-if="socialAccounts.find((a) => a.provider === p.key)" class="text-muted-foreground"
                                        >· {{ socialAccounts.find((a) => a.provider === p.key)?.email }}</span
                                    ></span
                                >
                                <button
                                    v-if="socialAccounts.find((a) => a.provider === p.key)"
                                    type="button"
                                    class="btn-secondary btn-sm"
                                    @click="
                                        router.delete(profileRoutes.social.destroy(socialAccounts.find((a) => a.provider === p.key)!.id).url, {
                                            preserveScroll: true,
                                        })
                                    "
                                >
                                    Disconnect
                                </button>
                                <a v-else :href="socialRoutes.redirect(p.key).url" class="btn-secondary btn-sm">Connect</a>
                            </li>
                        </ul>
                    </div>
                    <div id="devices" class="scroll-mt-6"><DevicesCard :devices="devices" /></div>
                    <SignInHistory :events="signIns" />
                </div>
            </section>

            <section class="panel rise" style="--i: 4" aria-labelledby="h-data">
                <h2 id="h-data" class="flex items-center gap-2 text-lg font-semibold"><Download class="ic-md text-muted-foreground" />Your data</h2>
                <p class="mt-1 mb-4 text-sm text-muted-foreground">
                    The JSON export covers your account, sign-in history and records from teams you own, including clients, invoices, expenses and
                    payments. Save PDFs and uploaded receipts separately. The export excludes passwords and secret keys.
                </p>
                <a :href="profileRoutes.export().url" class="btn-secondary" download><Download class="ic" />Download my data</a>
            </section>

            <section class="panel rise border-destructive/30" style="--i: 5" aria-labelledby="h-del">
                <h2 id="h-del" class="flex items-center gap-2 text-lg font-semibold text-destructive"><Trash2 class="ic-md" />Delete account</h2>
                <p class="mt-1 mb-4 text-sm text-muted-foreground">
                    Removes your account and the teams you own, with their clients and invoices. Teams you were invited to keep their invoices. Export
                    records, save attachments and confirm subscription cancellation in Billing before deleting.
                </p>
                <button type="button" class="btn-danger" @click="deleting = true">Delete account</button>
            </section>
        </div>

        <Modal
            v-model:open="deleting"
            title="Delete your account?"
            description="You will lose access to your account and the teams you own. Enter your password to confirm."
        >
            <form class="grid gap-4" @submit.prevent="deleteAccount">
                <Field label="Password" for="del-pw" :error="del.errors.password"
                    ><input id="del-pw" v-model="del.password" type="password" class="field" autocomplete="current-password"
                /></Field>
                <div class="flex justify-end gap-3">
                    <button type="button" class="btn-secondary" @click="deleting = false">Cancel</button
                    ><button type="submit" class="btn-danger" :disabled="del.processing">Delete account</button>
                </div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
