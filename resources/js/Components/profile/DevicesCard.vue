<script setup lang="ts">
// Browsers signed in to this account: sign one out, or all but this one (needs the password).
import { ref, type Component } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { LogOut, Monitor, MonitorSmartphone, Smartphone, Tablet } from 'lucide-vue-next';
import Modal from '@/Components/ui/Modal.vue';
import Field from '@/Components/ui/Field.vue';
import type { UserDevice } from '@/types/account';
import { formatDateTime, timeAgo } from '@/lib/dates';
import devicesRoutes from '@/routes/devices';

defineProps<{ devices: UserDevice[] }>();

const icons: Record<string, Component> = { desktop: Monitor, phone: Smartphone, tablet: Tablet };
const all = ref(false);
const busy = ref<number | null>(null);
function signOut(d: UserDevice) {
    busy.value = d.id;
    router.delete(devicesRoutes.destroy(d.id).url, { preserveScroll: true, onFinish: () => (busy.value = null) });
}

const asking = ref(false);
const form = useForm({ password: '' });
function signOutOthers() {
    form.post(devicesRoutes.destroyOthers().url, {
        preserveScroll: true,
        onSuccess: () => {
            asking.value = false;
            form.reset();
        },
        onError: () => form.reset(),
    });
}
</script>

<template>
    <div class="well p-4">
        <div class="flex flex-wrap items-start gap-4">
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-md bg-card text-muted-foreground"
                ><MonitorSmartphone class="ic-md"
            /></span>
            <div class="min-w-0 flex-1 max-sm:basis-[60%]">
                <div class="font-medium">Signed-in devices</div>
                <p class="text-sm text-muted-foreground">Browsers used in the last 30 days. Sign out any you don’t recognize.</p>
            </div>
            <button v-if="devices.length > 1" type="button" class="btn-secondary btn-sm max-sm:ml-14" @click="asking = true">
                <LogOut class="ic" />Sign out others
            </button>
        </div>
        <ul class="mt-4 rounded-md bg-card text-sm">
            <li
                v-for="d in all ? devices : devices.slice(0, 3)"
                :key="d.id"
                class="flex flex-wrap items-center gap-3 px-4 py-3"
                :class="busy === d.id && 'opacity-60'"
            >
                <component :is="icons[d.device.type] ?? Monitor" class="ic-md text-muted-foreground" />
                <div class="min-w-0 flex-1">
                    <div class="font-medium wrap-anywhere">
                        {{ d.device.label }} <span v-if="d.current" class="badge b-paid ml-1">This device</span>
                    </div>
                    <!-- wrap-anywhere: a phone network's IPv6 address is one 39-character word, and pushed the page sideways -->
                    <div class="text-xs wrap-anywhere text-muted-foreground">
                        {{ d.ip }} · <template v-if="d.current">active now</template
                        ><time v-else :datetime="d.last_active_at ?? undefined" :title="formatDateTime(d.last_active_at)"
                            >active {{ timeAgo(d.last_active_at) }}</time
                        >
                    </div>
                </div>
                <button v-if="!d.current" type="button" class="btn-secondary btn-sm" :disabled="busy === d.id" @click="signOut(d)">Sign out</button>
            </li>
        </ul>
        <button v-if="devices.length > 3 && !all" type="button" class="btn-ghost btn-sm mt-2" @click="all = true">
            Show all {{ devices.length }}
        </button>
    </div>

    <Modal
        v-model:open="asking"
        title="Sign out of other devices?"
        description="Every browser but this one is signed out, including ones set to stay signed in. Enter your password to confirm."
        size="max-w-md"
    >
        <form class="grid gap-4" @submit.prevent="signOutOthers">
            <Field label="Password" for="others-pw" :error="form.errors.password"
                ><input id="others-pw" v-model="form.password" type="password" class="field" autocomplete="current-password" required
            /></Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="asking = false">Cancel</button
                ><button type="submit" class="btn-primary" :disabled="form.processing">Sign out others</button>
            </div>
        </form>
    </Modal>
</template>
