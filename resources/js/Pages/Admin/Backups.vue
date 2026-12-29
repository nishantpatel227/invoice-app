<script setup lang="ts">
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Check, Copy, Download, ExternalLink } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import Field from '@/Components/ui/Field.vue';
import { confirmPassword } from '@/lib/confirmPassword';
import backups from '@/routes/admin/backups';

const props = defineProps<{
    nightly: { at: string; size: string } | null;
    keepDays: number;
    drive: { connected: boolean; sentAt: string | null; error: string | null; folder: string | null; keep: number };
    password: string;
    script: string;
}>();

const form = useForm({ url: '' });
const copied = ref('');
const stopping = ref(false);

async function copy(what: 'password' | 'script') {
    await navigator.clipboard?.writeText(props[what]);
    copied.value = what;
    setTimeout(() => (copied.value = ''), 1800);
}

/** Each change needs a recent password; asking first keeps what was typed. */
async function confirmed(then: () => void) {
    try {
        await confirmPassword();
    } catch {
        return;
    }
    then();
}
const connect = () => confirmed(() => form.put(backups.connect().url, { preserveScroll: true, onSuccess: () => form.reset() }));
const send = () => confirmed(() => form.post(backups.send().url, { preserveScroll: true }));
const disconnect = () => confirmed(() => router.delete(backups.disconnect().url, { preserveScroll: true }));
</script>

<template>
    <AdminLayout title="Backups">
        <h1 class="mb-6 text-2xl font-semibold">Backups</h1>
        <div class="grid max-w-3xl gap-6">
            <section class="panel" aria-labelledby="h-server">
                <h2 id="h-server" class="ct">On the server</h2>
                <p class="mt-2 text-sm" data-test="nightly">
                    <template v-if="nightly">Last copy: {{ nightly.at }} ({{ nightly.size }})</template>
                    <template v-else>No copy yet.</template>
                </p>
                <p class="mt-1 text-sm text-muted-foreground">Made every night and kept for {{ keepDays }} days.</p>
                <a :href="backups.download().url" class="btn-secondary mt-4 w-max" data-test="download"><Download class="ic" />Download a copy</a>
            </section>

            <section class="panel" aria-labelledby="h-password">
                <h2 id="h-password" class="ct">Password for the copies</h2>
                <p class="mt-2 text-sm text-muted-foreground">
                    Every downloaded or Google Drive copy is a zip file locked with this password. Save it in your password manager now: without it,
                    nobody can open them.
                </p>
                <div class="mt-4 flex flex-col items-start gap-3 sm:flex-row sm:items-center">
                    <code class="max-w-full rounded-lg bg-pill px-4 py-3 text-sm break-all select-all" data-test="password">{{ password }}</code>
                    <button type="button" class="btn-secondary shrink-0" @click="copy('password')">
                        <Check v-if="copied === 'password'" class="ic" /><Copy v-else class="ic" />{{ copied === 'password' ? 'Copied' : 'Copy' }}
                    </button>
                </div>
            </section>

            <section class="panel" aria-labelledby="h-drive">
                <h2 id="h-drive" class="ct">In your Google Drive</h2>
                <template v-if="drive.connected">
                    <p class="mt-2 text-sm" data-test="sent">Last copy: {{ drive.sentAt ?? 'none yet' }}</p>
                    <p class="mt-1 text-sm text-muted-foreground">Sent every week. The last {{ drive.keep }} are kept.</p>
                    <p v-if="form.errors.url || drive.error" class="err mt-3" role="alert">
                        The latest try didn’t work. {{ form.errors.url || drive.error }}
                    </p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <a v-if="drive.folder" :href="drive.folder" target="_blank" rel="noopener" class="btn-primary"
                            ><ExternalLink class="ic" />Open the folder</a
                        >
                        <button type="button" class="btn-secondary" :disabled="form.processing" data-test="send" @click="send">
                            {{ form.processing ? 'Sending…' : 'Send one now' }}
                        </button>
                        <button type="button" class="btn-ghost" @click="stopping = true">Stop weekly copies</button>
                    </div>
                </template>
                <template v-else>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Not set up yet. It takes about 5 minutes, once, on a computer. After that a copy is sent every week.
                    </p>
                    <ol class="mt-4 grid list-decimal gap-4 pl-5 text-sm">
                        <li>
                            <button type="button" class="btn-secondary btn-sm" data-test="copy-script" @click="copy('script')">
                                <Check v-if="copied === 'script'" class="ic" /><Copy v-else class="ic" />{{
                                    copied === 'script' ? 'Copied' : 'Copy script'
                                }}
                            </button>
                        </li>
                        <li>
                            Open
                            <a
                                href="https://script.google.com/create"
                                target="_blank"
                                rel="noopener"
                                class="text-primary underline underline-offset-2"
                                >a new Google script</a
                            >
                            with the Google account you want the copies in. Delete what’s there, paste the script and save.
                        </li>
                        <li>Choose <b>Deploy</b>, <b>New deployment</b>, then the gear and <b>Web app</b>.</li>
                        <li>Leave <b>Execute as</b> on <b>Me</b>, set <b>Who has access</b> to <b>Anyone</b>, and choose <b>Deploy</b>.</li>
                        <li>
                            Choose <b>Authorize access</b> and your account. Google warns that it hasn’t checked the app, because it’s your own
                            script: choose <b>Advanced</b>, <b>Go to</b> the project, then <b>Allow</b>.
                        </li>
                        <li>
                            Copy the <b>Web app</b> link and paste it here.
                            <form class="mt-2 grid gap-3" @submit.prevent="connect">
                                <Field :error="form.errors.url">
                                    <input
                                        id="b-url"
                                        v-model="form.url"
                                        type="url"
                                        class="field"
                                        aria-label="Web app link"
                                        placeholder="https://script.google.com/macros/s/…/exec"
                                        autocomplete="off"
                                    />
                                </Field>
                                <button type="submit" class="btn-primary w-max" :disabled="form.processing" data-test="connect">
                                    {{ form.processing ? 'Sending the first copy…' : 'Connect and send a copy' }}
                                </button>
                            </form>
                        </li>
                    </ol>
                </template>
            </section>
        </div>
        <ConfirmDialog
            v-model:open="stopping"
            title="Stop weekly copies?"
            description="New copies won’t go to Google Drive any more. Those already there stay."
            confirm-label="Stop"
            @confirm="disconnect"
        />
    </AdminLayout>
</template>
