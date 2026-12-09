<script setup lang="ts">
// After sign-up or sign-in: offer to save the invoices made in the free generator (kept in
// this browser) to the account. They are sent once, then cleared from the browser.
import { useCan } from '@/lib/can';
import { clearGuestHistory, dataUrlToFile, loadGuestHistory, loadGuestLogo } from '@/lib/guestHistory';
import { importMethod } from '@/routes/guest-invoices';
import { router, usePage } from '@inertiajs/vue3';
import { FileDown } from 'lucide-vue-next';
import { onMounted, ref } from 'vue';

const DISMISSED_KEY = 'invoflow.guest-import.dismissed';
const page = usePage();
const can = useCan();
const dialog = ref<HTMLDialogElement | null>(null);
const count = ref(0);
const busy = ref(false);
const error = ref('');

onMounted(() => {
    if (!can.value.edit) return;
    try {
        if (window.sessionStorage.getItem(DISMISSED_KEY)) return;
    } catch {
        // no session storage: ask anyway
    }

    count.value = loadGuestHistory().invoices.length;
    if (count.value > 0) dialog.value?.showModal();
});

function notNow() {
    try {
        window.sessionStorage.setItem(DISMISSED_KEY, '1');
    } catch {
        // it will ask again on the next page
    }
    dialog.value?.close();
}

function save() {
    const logo = loadGuestLogo();
    busy.value = true;
    error.value = '';

    router.post(
        importMethod().url,
        { invoices: JSON.stringify(loadGuestHistory().invoices), ...(logo ? { logo: dataUrlToFile(logo) } : {}) },
        {
            onSuccess: () => {
                clearGuestHistory();
                dialog.value?.close();
            },
            onError: (errors) => (error.value = errors.invoices ?? errors.logo ?? 'Your invoices couldn’t be saved. Please try again.'),
            onFinish: () => (busy.value = false),
        },
    );
}
</script>

<template>
    <dialog
        ref="dialog"
        aria-labelledby="guest-import-heading"
        aria-describedby="guest-import-description"
        class="panel fixed inset-0 m-auto w-[calc(100%-2rem)] max-w-md p-6 text-foreground backdrop:bg-slate-950/50 sm:p-8"
        @cancel.prevent="notNow"
    >
        <FileDown class="mb-4 size-6 text-primary" aria-hidden="true" />
        <h2 id="guest-import-heading" class="text-xl font-semibold">
            Save {{ count === 1 ? 'your invoice' : `your ${count} invoices` }} to your account?
        </h2>
        <p id="guest-import-description" class="mt-2 text-sm text-muted-foreground">
            {{ count === 1 ? 'The invoice' : 'The invoices' }} you made in the free generator {{ count === 1 ? 'is' : 'are' }} kept in this browser.
            Save {{ count === 1 ? 'it' : 'them' }} to {{ page.props.auth.team?.name ?? 'your account' }} as drafts, and
            {{ count === 1 ? 'it' : 'they' }}’ll be removed from the browser.
        </p>
        <p v-if="error" role="alert" class="mt-3 text-sm text-destructive">{{ error }}</p>
        <div class="mt-6 grid gap-2 sm:flex sm:flex-wrap">
            <button type="button" class="btn-primary h-11 w-full sm:w-auto" :disabled="busy" @click="save">
                {{ busy ? 'Saving…' : 'Save to my account' }}
            </button>
            <button type="button" class="btn-secondary h-11 w-full sm:w-auto" :disabled="busy" @click="notNow">Not now</button>
        </div>
    </dialog>
</template>
