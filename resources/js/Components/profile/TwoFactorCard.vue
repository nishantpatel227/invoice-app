<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import { Copy, Download, LoaderCircle, ShieldCheck, Smartphone } from 'lucide-vue-next';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import { confirmPassword } from '@/lib/confirmPassword';
import { toast } from '@/lib/toast';
import twoFactorRoutes from '@/routes/two-factor';

const props = defineProps({ enabled: Boolean, pending: Boolean });

const step = ref<'resume' | 'setup' | 'codes' | null>(props.pending ? 'resume' : null);
const qr = ref('');
const secret = ref('');
const code = ref('');
const codeError = ref('');
const recovery = ref<string[]>([]);
const busy = ref(false);
const confirmOff = ref(false);

const reload = () => router.reload({ only: ['twoFactor'] });

async function guarded(fn: () => Promise<unknown>) {
    busy.value = true;
    try {
        await confirmPassword();
        await fn();
    } catch (e) {
        if (!(e instanceof Error) || e.message !== 'cancelled') toast('Something went wrong. Please try again.', { type: 'error' });
    } finally {
        busy.value = false;
    }
}

async function loadSetup() {
    const [{ data: q }, { data: k }] = await Promise.all([axios.get(twoFactorRoutes.qrCode().url), axios.get(twoFactorRoutes.secretKey().url)]);
    qr.value = q.svg;
    secret.value = k.secretKey;
    step.value = 'setup';
}

const enable = () =>
    guarded(async () => {
        await axios.post(twoFactorRoutes.enable().url);
        await loadSetup();
    });
const resume = () => guarded(loadSetup);

async function confirmCode() {
    busy.value = true;
    codeError.value = '';
    try {
        await axios.post(twoFactorRoutes.confirm().url, { code: code.value.replace(/\s/g, '') });
        const { data } = await axios.get(twoFactorRoutes.recoveryCodes().url);
        recovery.value = data;
        step.value = 'codes';
        reload();
    } catch (e) {
        codeError.value =
            (axios.isAxiosError(e) ? e.response?.data?.errors?.code?.[0] : undefined) ??
            'That code didn’t work. Check the time on your phone and try again.';
    } finally {
        busy.value = false;
    }
}

const showCodes = () =>
    guarded(async () => {
        const { data } = await axios.get(twoFactorRoutes.recoveryCodes().url);
        recovery.value = data;
        step.value = 'codes';
    });
const regenerate = () =>
    guarded(async () => {
        await axios.post(twoFactorRoutes.regenerateRecoveryCodes().url);
        const { data } = await axios.get(twoFactorRoutes.recoveryCodes().url);
        recovery.value = data;
        step.value = 'codes';
        toast('New recovery codes made. The old ones no longer work.');
    });
const disable = () =>
    guarded(async () => {
        await axios.delete(twoFactorRoutes.disable().url);
        confirmOff.value = false;
        step.value = null;
        toast('Two-factor sign-in is off.', { type: 'info' });
        reload();
    });

function copyCodes() {
    navigator.clipboard?.writeText(recovery.value.join('\n'));
    toast('Recovery codes copied');
}
function downloadCodes() {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(
        new Blob([`InvoFlow recovery codes\nEach code works once.\n\n${recovery.value.join('\n')}\n`], { type: 'text/plain' }),
    );
    a.download = 'invoflow-recovery-codes.txt';
    a.click();
}
</script>

<template>
    <div class="rounded-xl border border-border p-4">
        <div class="flex flex-wrap items-start gap-4">
            <span
                class="grid h-10 w-10 shrink-0 place-items-center rounded-xl"
                :class="enabled ? 'bg-(--paid-bg) text-(--paid-fg)' : 'bg-muted text-muted-foreground'"
                ><ShieldCheck v-if="enabled" class="h-5 w-5" /><Smartphone v-else class="h-5 w-5"
            /></span>
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2 font-medium">Two-factor sign-in <span v-if="enabled" class="badge b-paid">On</span></div>
                <p class="text-sm text-muted-foreground">
                    After your password, enter a code from an authenticator app like 1Password, Google Authenticator or Authy.
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <template v-if="enabled">
                    <button type="button" class="btn-secondary btn-sm" :disabled="busy" @click="showCodes">Recovery codes</button>
                    <button type="button" class="btn-secondary btn-sm text-destructive" :disabled="busy" @click="confirmOff = true">Turn off</button>
                </template>
                <button v-else-if="step === 'resume'" type="button" class="btn-primary btn-sm" :disabled="busy" @click="resume">Finish setup</button>
                <button v-else-if="!step" type="button" class="btn-primary btn-sm" :disabled="busy" @click="enable">
                    <LoaderCircle v-if="busy" class="ic animate-spin" />Turn on
                </button>
            </div>
        </div>

        <!-- Step 1: scan and confirm -->
        <div v-if="step === 'setup'" class="pop mt-5 grid gap-5 border-t border-border pt-5 sm:grid-cols-[auto_minmax(0,1fr)]">
            <div class="w-max rounded-xl bg-white p-3" v-html="qr" aria-label="QR code for your authenticator app"></div>
            <div class="grid content-start gap-3 text-sm">
                <p><b class="font-medium">1.</b> Scan the QR code with your authenticator app.</p>
                <p class="text-muted-foreground">
                    Can't scan? Enter this key:
                    <code class="rounded bg-muted px-1.5 py-0.5 font-mono text-xs break-all text-foreground">{{ secret }}</code>
                </p>
                <p><b class="font-medium">2.</b> Enter the 6-digit code it shows.</p>
                <form class="flex flex-wrap items-start gap-2" @submit.prevent="confirmCode">
                    <div>
                        <input
                            v-model="code"
                            class="field num w-40 text-center text-lg tracking-[0.3em]"
                            :class="codeError && 'field-err'"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            maxlength="7"
                            placeholder="000000"
                            aria-label="Authentication code"
                        />
                        <p v-if="codeError" class="err max-w-64">{{ codeError }}</p>
                    </div>
                    <button type="submit" class="btn-primary" :disabled="busy || code.replace(/\s/g, '').length < 6">Confirm</button>
                    <button type="button" class="btn-ghost" @click="step = 'resume'">Later</button>
                </form>
            </div>
        </div>

        <!-- Recovery codes -->
        <div v-if="step === 'codes'" class="pop mt-5 border-t border-border pt-5">
            <p class="text-sm">
                <b class="font-medium">Save your recovery codes.</b>
                <span class="text-muted-foreground"
                    >If you lose your phone, each code lets you sign in once. Keep them somewhere safe, like a password manager.</span
                >
            </p>
            <ul class="num mt-3 grid grid-cols-2 gap-2 rounded-xl bg-muted p-4 font-mono text-sm sm:grid-cols-4">
                <li v-for="c in recovery" :key="c">{{ c }}</li>
            </ul>
            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" class="btn-secondary btn-sm" @click="copyCodes"><Copy class="ic" />Copy</button>
                <button type="button" class="btn-secondary btn-sm" @click="downloadCodes"><Download class="ic" />Download</button>
                <button type="button" class="btn-ghost btn-sm" :disabled="busy" @click="regenerate">Make new codes</button>
                <button type="button" class="btn-primary btn-sm ml-auto" @click="step = null">Done</button>
            </div>
        </div>

        <ConfirmDialog
            v-model:open="confirmOff"
            title="Turn off two-factor sign-in?"
            description="Signing in will only need your password. Your recovery codes stop working."
            confirm-label="Turn off"
            :busy="busy"
            @confirm="disable"
        />
    </div>
</template>
