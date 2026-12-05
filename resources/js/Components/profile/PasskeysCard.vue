<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import { Passkeys } from '@laravel/passkeys';
import { Fingerprint, KeyRound, Trash2 } from 'lucide-vue-next';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import Modal from '@/Components/ui/Modal.vue';
import Field from '@/Components/ui/Field.vue';
import { confirmPassword } from '@/lib/confirmPassword';
import { toast } from '@/lib/toast';
import { formatDate } from '@/lib/dates';
import type { Passkey } from '@/types/account';
import passkeyRoutes from '@/routes/passkey';

withDefaults(defineProps<{ passkeys?: Passkey[] }>(), { passkeys: () => [] });

const supported = computed(() => typeof window !== 'undefined' && !!window.PublicKeyCredential);
const naming = ref(false);
const name = ref('');
const busy = ref(false);
const removing = ref<Passkey | null>(null);

function guessName() {
    const ua = navigator.userAgent;
    const device = /iPhone/.test(ua)
        ? 'iPhone'
        : /iPad/.test(ua)
          ? 'iPad'
          : /Android/.test(ua)
            ? 'Android phone'
            : /Mac/.test(ua)
              ? 'Mac'
              : /Windows/.test(ua)
                ? 'Windows PC'
                : 'This device';
    const browser = /Edg\//.test(ua)
        ? 'Edge'
        : /Chrome\//.test(ua)
          ? 'Chrome'
          : /Firefox\//.test(ua)
            ? 'Firefox'
            : /Safari\//.test(ua)
              ? 'Safari'
              : '';
    return browser ? `${device} · ${browser}` : device;
}

async function start() {
    try {
        await confirmPassword();
        name.value = guessName();
        naming.value = true;
    } catch {
        /* cancelled */
    }
}

async function add() {
    busy.value = true;
    try {
        await Passkeys.register({ name: name.value.trim() || guessName() });
        naming.value = false;
        toast('Passkey added. Next time, sign in with it instead of your password.');
        router.reload({ only: ['passkeys'] });
    } catch (e) {
        const err = e instanceof Error ? e : null;
        if (err?.name !== 'NotAllowedError') toast(err?.message || 'The passkey wasn’t saved.', { type: 'error' });
    } finally {
        busy.value = false;
    }
}

async function remove() {
    busy.value = true;
    try {
        await confirmPassword();
        if (removing.value) await axios.delete(passkeyRoutes.destroy(removing.value.id).url);
        toast('Passkey removed.', { type: 'info' });
        removing.value = null;
        router.reload({ only: ['passkeys'] });
    } catch (e) {
        if (!(e instanceof Error) || e.message !== 'cancelled') toast('That passkey couldn’t be removed.', { type: 'error' });
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="rounded-xl border border-border p-4">
        <div class="flex flex-wrap items-start gap-4">
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-muted text-muted-foreground"><Fingerprint class="h-5 w-5" /></span>
            <div class="min-w-0 flex-1">
                <div class="font-medium">Passkeys</div>
                <p class="text-sm text-muted-foreground">
                    Sign in with your fingerprint, face or device PIN instead of a password. Safer, and nothing to remember.
                </p>
            </div>
            <button
                type="button"
                class="btn-primary btn-sm"
                :disabled="!supported"
                :title="supported ? '' : 'This browser doesn’t support passkeys'"
                @click="start"
            >
                <KeyRound class="ic" />Add passkey
            </button>
        </div>
        <ul v-if="passkeys.length" class="mt-4 divide-y divide-border rounded-lg border border-border">
            <li v-for="p in passkeys" :key="p.id" class="flex items-center gap-3 px-4 py-3 text-sm">
                <KeyRound class="ic text-muted-foreground" />
                <div class="min-w-0 flex-1">
                    <div class="truncate font-medium">{{ p.name }}</div>
                    <div class="text-xs text-muted-foreground">
                        Added {{ formatDate(p.created_at) }} · {{ p.last_used_at ? 'last used ' + formatDate(p.last_used_at) : 'not used yet' }}
                    </div>
                </div>
                <button type="button" class="btn-icon h-8 w-8" :aria-label="`Remove ${p.name}`" @click="removing = p"><Trash2 class="ic" /></button>
            </li>
        </ul>

        <Modal v-model:open="naming" title="Name this passkey" description="So you can tell your devices apart later.">
            <form class="grid gap-4" @submit.prevent="add">
                <Field label="Name" for="pk-name"><input id="pk-name" v-model="name" class="field" maxlength="60" /></Field>
                <div class="flex justify-end gap-3">
                    <button type="button" class="btn-secondary" @click="naming = false">Cancel</button
                    ><button type="submit" class="btn-primary" :disabled="busy">{{ busy ? 'Waiting for your device…' : 'Continue' }}</button>
                </div>
            </form>
        </Modal>
        <ConfirmDialog
            :open="!!removing"
            :title="`Remove ${removing?.name}?`"
            description="You won't be able to sign in with it any more."
            confirm-label="Remove"
            :busy="busy"
            @update:open="(v) => !v && (removing = null)"
            @confirm="remove"
        />
    </div>
</template>
