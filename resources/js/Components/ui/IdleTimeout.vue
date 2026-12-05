<script setup lang="ts">
// Signs out after the session's idle time. Activity in any tab counts, and keeps the server session alive.
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { Clock } from 'lucide-vue-next';
import Modal from '@/Components/ui/Modal.vue';
import { logout } from '@/routes';
import sessionRoutes from '@/routes/session';

const KEY = 'invoflow-last-activity';
const WARN_SECONDS = 120;
const PING_EVERY = 5 * 60 * 1000;

const page = usePage();
const minutes = computed(() => page.props.idleMinutes);
const warning = ref(false);
const left = ref(WARN_SECONDS);
let lastPing = Date.now();
let lastWrite = 0;
let timer: ReturnType<typeof setTimeout> | undefined;

const lastActivity = () => Number(localStorage.getItem(KEY)) || Date.now();

function activity() {
    if (warning.value) return; // only the button keeps them signed in once warned
    const now = Date.now();
    if (now - lastWrite > 5000) {
        localStorage.setItem(KEY, String(now));
        lastWrite = now;
    }
    // Moving around a page doesn't reach the server, so tell it they're still here
    if (now - lastPing > PING_EVERY) {
        lastPing = now;
        axios.post(sessionRoutes.ping().url).catch(() => {});
    }
}

function stay() {
    warning.value = false;
    localStorage.setItem(KEY, String(Date.now()));
    lastPing = Date.now();
    axios.post(sessionRoutes.ping().url).catch(() => {});
}

function tick() {
    if (!minutes.value) return;
    const idle = (Date.now() - lastActivity()) / 1000;
    const total = minutes.value * 60;
    if (idle >= total) {
        clearInterval(timer);
        router.post(sessionRoutes.expire().url);
    } else if (idle >= total - WARN_SECONDS) {
        warning.value = true;
        left.value = Math.max(0, Math.round(total - idle));
    } else if (warning.value) {
        warning.value = false; // another tab chose to stay
    }
}

const events = ['pointerdown', 'keydown', 'scroll', 'mousemove', 'touchstart'];
onMounted(() => {
    localStorage.setItem(KEY, String(Date.now()));
    events.forEach((e) => window.addEventListener(e, activity, { passive: true, capture: true }));
    timer = setInterval(tick, 1000);
});
onUnmounted(() => {
    events.forEach((e) => window.removeEventListener(e, activity, { capture: true }));
    clearInterval(timer);
});

const countdown = computed(() => `${Math.floor(left.value / 60)}:${String(left.value % 60).padStart(2, '0')}`);
</script>

<template>
    <Modal
        :open="warning"
        title="Still there?"
        :description="`For your security, you'll be signed out in ${countdown}.`"
        size="max-w-sm"
        @update:open="(v) => !v && stay()"
    >
        <div class="flex items-center gap-3 rounded-xl bg-muted p-4 text-sm text-muted-foreground">
            <Clock class="h-5 w-5 shrink-0" />
            <span>No activity for a while. Unsaved changes in the invoice editor are kept as a draft.</span>
        </div>
        <div class="mt-4 flex justify-end gap-2">
            <button type="button" class="btn-secondary" @click="router.post(logout().url)">Sign out</button>
            <button type="button" class="btn-primary" @click="stay">Stay signed in</button>
        </div>
    </Modal>
</template>
