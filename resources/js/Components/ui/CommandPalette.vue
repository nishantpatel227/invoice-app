<script setup lang="ts">
import { computed, nextTick, ref, watch, type Component } from 'vue';
import { router } from '@inertiajs/vue3';
import { DialogRoot, DialogPortal, DialogOverlay, DialogContent, DialogTitle } from 'reka-ui';
import {
    BarChart3,
    BookOpen,
    Building2,
    CornerDownLeft,
    FileSignature,
    FileText,
    History,
    LayoutDashboard,
    Plus,
    Repeat,
    Search,
    Shield,
    Trash2,
    UserPlus,
    Users,
} from 'lucide-vue-next';
import axios from 'axios';
import { formatMoney } from '@/lib/money';
import { statusLabels } from '@/lib/status';
import { useCan } from '@/lib/can';
import { dashboard, search } from '@/routes';
import activityRoutes from '@/routes/activity';
import businessRoutes from '@/routes/business';
import clientsRoutes from '@/routes/clients';
import estimatesRoutes from '@/routes/estimates';
import invoicesRoutes from '@/routes/invoices';
import productsRoutes from '@/routes/products';
import profileRoutes from '@/routes/profile';
import recurringRoutes from '@/routes/recurring';
import reportsRoutes from '@/routes/reports';
import teamRoutes from '@/routes/team';
import trashRoutes from '@/routes/trash';

const open = defineModel('open', { type: Boolean, default: false });
const can = useCan();

const query = ref('');
type SearchInvoice = { id: number; number: string; client: string | null; status: string; total: number; currency: string };
type SearchClient = { id: number; name: string; company_name: string | null; email: string | null };
type Item = { group: string; label: string; icon: Component; href: () => string; meta?: string; edit?: boolean };
const results = ref<{ invoices: SearchInvoice[]; clients: SearchClient[] }>({ invoices: [], clients: [] });
const selected = ref(0);
const loading = ref(false);
const input = ref<HTMLInputElement | null>(null);

const actions: Item[] = [
    { group: 'Actions', label: 'New invoice', icon: Plus, href: () => invoicesRoutes.create().url, edit: true },
    { group: 'Actions', label: 'New estimate', icon: FileSignature, href: () => estimatesRoutes.create().url, edit: true },
    { group: 'Actions', label: 'New client', icon: UserPlus, href: () => clientsRoutes.create().url, edit: true },
    { group: 'Go to', label: 'Dashboard', icon: LayoutDashboard, href: () => dashboard().url },
    { group: 'Go to', label: 'Invoices', icon: FileText, href: () => invoicesRoutes.index().url },
    { group: 'Go to', label: 'Clients', icon: Users, href: () => clientsRoutes.index().url },
    { group: 'Go to', label: 'Estimates', icon: FileSignature, href: () => estimatesRoutes.index().url },
    { group: 'Go to', label: 'Recurring invoices', icon: Repeat, href: () => recurringRoutes.index().url },
    { group: 'Go to', label: 'Reports & exports', icon: BarChart3, href: () => reportsRoutes.index().url },
    { group: 'Go to', label: 'Products & services', icon: BookOpen, href: () => productsRoutes.index().url },
    { group: 'Go to', label: 'Business settings', icon: Building2, href: () => businessRoutes.edit().url },
    { group: 'Go to', label: 'Activity', icon: History, href: () => activityRoutes.index().url },
    { group: 'Go to', label: 'Trash', icon: Trash2, href: () => trashRoutes.index().url },
    { group: 'Go to', label: 'Team & people', icon: Users, href: () => teamRoutes.show().url },
    { group: 'Go to', label: 'Profile & security', icon: Shield, href: () => profileRoutes.edit().url },
];

const items = computed<Item[]>(() => {
    const q = query.value.trim().toLowerCase();
    const acts = actions.filter((a) => (!a.edit || can.value.edit) && (!q || a.label.toLowerCase().includes(q)));
    const invoices = results.value.invoices.map((i) => ({
        group: 'Invoices',
        icon: FileText,
        label: `${i.number}${i.client ? ' · ' + i.client : ''}`,
        meta: i.status === 'overdue' ? statusLabels.overdue : formatMoney(i.total, i.currency),
        href: () => invoicesRoutes.show(i.id).url,
    }));
    const clients = results.value.clients.map((c) => ({
        group: 'Clients',
        icon: Users,
        label: c.name,
        meta: (c.company_name !== c.name && c.company_name) || c.email || '',
        href: () => clientsRoutes.show(c.id).url,
    }));
    return [...acts, ...invoices, ...clients];
});

let timer: ReturnType<typeof setTimeout> | undefined;
let seq = 0;
watch(query, (q) => {
    selected.value = 0;
    clearTimeout(timer);
    if (!q.trim()) {
        results.value = { invoices: [], clients: [] };
        return;
    }
    timer = setTimeout(async () => {
        const mine = ++seq;
        loading.value = true;
        try {
            const { data } = await axios.get(search().url, { params: { q } });
            if (mine === seq) results.value = data;
        } finally {
            if (mine === seq) loading.value = false;
        }
    }, 150);
});

watch(open, (v) => {
    if (v) {
        query.value = '';
        selected.value = 0;
        nextTick(() => input.value?.focus());
    }
});

function pick(item: Item | undefined) {
    if (!item) return;
    open.value = false;
    router.visit(item.href());
}

function onKey(e: KeyboardEvent) {
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        selected.value = Math.min(selected.value + 1, items.value.length - 1);
        scroll();
    }
    if (e.key === 'ArrowUp') {
        e.preventDefault();
        selected.value = Math.max(selected.value - 1, 0);
        scroll();
    }
    if (e.key === 'Enter') {
        e.preventDefault();
        pick(items.value[selected.value]);
    }
}

function scroll() {
    nextTick(() => document.getElementById(`cmd-${selected.value}`)?.scrollIntoView({ block: 'nearest' }));
}
</script>

<template>
    <DialogRoot v-model:open="open">
        <DialogPortal>
            <DialogOverlay class="fixed inset-0 z-50 bg-black/45 data-[state=open]:animate-[fade-in_.15s]" />
            <DialogContent
                class="pop fixed top-[10vh] left-1/2 z-50 w-[calc(100%-32px)] max-w-lg -translate-x-1/2 overflow-hidden rounded-xl border border-border bg-card text-foreground focus:outline-none"
                style="box-shadow: var(--shadow-lg)"
                @open-auto-focus.prevent
            >
                <DialogTitle class="sr-only">Search</DialogTitle>
                <div class="flex items-center gap-3 border-b border-border px-4">
                    <Search class="ic text-muted-foreground" />
                    <input
                        ref="input"
                        v-model="query"
                        @keydown="onKey"
                        class="h-12 flex-1 border-0 bg-transparent p-0 text-base outline-none placeholder:text-muted-foreground focus:ring-0"
                        placeholder="Search invoices, clients, actions"
                        aria-label="Search"
                        autocomplete="off"
                        role="combobox"
                        aria-expanded="true"
                        aria-controls="cmd-list"
                        :aria-activedescendant="`cmd-${selected}`"
                    />
                    <kbd class="rounded border border-border px-1.5 text-[11px] text-muted-foreground">Esc</kbd>
                </div>
                <ul id="cmd-list" role="listbox" class="max-h-80 overflow-y-auto p-2">
                    <template v-for="(item, n) in items" :key="item.group + item.label + n">
                        <li
                            v-if="n === 0 || items[n - 1].group !== item.group"
                            class="px-3 pt-3 pb-1 text-xs font-medium text-muted-foreground"
                            role="presentation"
                        >
                            {{ item.group }}
                        </li>
                        <li
                            :id="`cmd-${n}`"
                            role="option"
                            :aria-selected="n === selected"
                            class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm transition-colors"
                            :class="n === selected ? 'bg-primary-soft text-primary-soft-foreground' : 'hover:bg-muted'"
                            @mousemove="selected = n"
                            @click="pick(item)"
                        >
                            <component :is="item.icon" class="ic opacity-70" />
                            <span class="flex-1 truncate">{{ item.label }}</span>
                            <span v-if="item.meta" class="num shrink-0 text-xs text-muted-foreground">{{ item.meta }}</span>
                        </li>
                    </template>
                    <li v-if="!items.length" class="px-3 py-8 text-center text-sm text-muted-foreground">
                        {{ loading ? 'Searching…' : `No results for “${query}”` }}
                    </li>
                </ul>
                <div class="flex items-center gap-4 border-t border-border px-4 py-2 text-xs text-muted-foreground">
                    <span>↑↓ to move</span><span class="flex items-center gap-1"><CornerDownLeft class="ic" />to open</span>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
