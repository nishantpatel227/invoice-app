<script setup>
import { ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { KeyRound, Shield, Trash2 } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Field from '@/Components/ui/Field.vue';
import Modal from '@/Components/ui/Modal.vue';

defineProps({ mustVerifyEmail: Boolean, status: String });

const user = usePage().props.auth.user;
const profile = useForm({ name: user.name, email: user.email });
const password = useForm({ current_password: '', password: '', password_confirmation: '' });
const del = useForm({ password: '' });
const deleting = ref(false);

function savePassword() {
    password.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => password.reset(),
        onError: () => password.reset('password', 'password_confirmation'),
    });
}
function deleteAccount() {
    del.delete(route('profile.destroy'), { preserveScroll: true, onFinish: () => del.reset() });
}
</script>

<template>
    <AuthenticatedLayout title="Profile" :crumbs="[{ label: 'Account' }]" subtitle="Your name, email, password and security.">
        <div class="grid max-w-3xl gap-5">
            <section class="panel rise" style="--i: 1" aria-labelledby="h-prof">
                <h3 id="h-prof" class="text-lg font-semibold">Profile</h3>
                <p class="mb-4 text-sm text-muted-foreground">Your name appears as “From” on new invoices.</p>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="profile.patch(route('profile.update'), { preserveScroll: true })">
                    <Field label="Name or business name" for="p-name" :error="profile.errors.name"><input id="p-name" v-model="profile.name" class="field" required autocomplete="name" /></Field>
                    <Field label="Email" for="p-email" :error="profile.errors.email" :hint="mustVerifyEmail && !user.email_verified_at ? 'Not verified yet. Check your inbox for the link.' : 'Changing it means verifying the new address.'"><input id="p-email" v-model="profile.email" type="email" class="field" required autocomplete="username" /></Field>
                    <div class="sm:col-span-2"><button type="submit" class="btn-primary" :disabled="profile.processing || !profile.isDirty">Save profile</button></div>
                </form>
            </section>

            <section class="panel rise" style="--i: 2" aria-labelledby="h-pw">
                <h3 id="h-pw" class="flex items-center gap-2 text-lg font-semibold"><KeyRound class="h-5 w-5 text-muted-foreground" />Password</h3>
                <p class="mb-4 text-sm text-muted-foreground">Use a long password you don't use anywhere else.</p>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="savePassword">
                    <Field label="Current password" for="pw-cur" :error="password.errors.current_password" class="sm:col-span-2"><input id="pw-cur" v-model="password.current_password" type="password" class="field sm:max-w-[calc(50%-8px)]" autocomplete="current-password" /></Field>
                    <Field label="New password" for="pw-new" :error="password.errors.password"><input id="pw-new" v-model="password.password" type="password" class="field" autocomplete="new-password" /></Field>
                    <Field label="Confirm new password" for="pw-conf" :error="password.errors.password_confirmation"><input id="pw-conf" v-model="password.password_confirmation" type="password" class="field" autocomplete="new-password" /></Field>
                    <div class="sm:col-span-2"><button type="submit" class="btn-primary" :disabled="password.processing">Change password</button></div>
                </form>
            </section>

            <section id="security" class="panel rise scroll-mt-6" style="--i: 3" aria-labelledby="h-sec">
                <h3 id="h-sec" class="flex items-center gap-2 text-lg font-semibold"><Shield class="h-5 w-5 text-muted-foreground" />Security &amp; sessions</h3>
                <p class="mt-1 text-sm text-muted-foreground">Two-factor sign-in, passkeys and signed-in devices appear here.</p>
            </section>

            <section class="panel rise border-destructive/30" style="--i: 4" aria-labelledby="h-del">
                <h3 id="h-del" class="flex items-center gap-2 text-lg font-semibold text-destructive"><Trash2 class="h-5 w-5" />Delete account</h3>
                <p class="mt-1 mb-4 text-sm text-muted-foreground">Removes your account, clients and invoices for good. Download any PDFs you need first.</p>
                <button type="button" class="btn-danger" @click="deleting = true">Delete account</button>
            </section>
        </div>

        <Modal v-model:open="deleting" title="Delete your account?" description="Everything is removed for good. Enter your password to confirm.">
            <form class="grid gap-4" @submit.prevent="deleteAccount">
                <Field label="Password" for="del-pw" :error="del.errors.password"><input id="del-pw" v-model="del.password" type="password" class="field" autocomplete="current-password" /></Field>
                <div class="flex justify-end gap-3"><button type="button" class="btn-secondary" @click="deleting = false">Cancel</button><button type="submit" class="btn-danger" :disabled="del.processing">Delete account</button></div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
