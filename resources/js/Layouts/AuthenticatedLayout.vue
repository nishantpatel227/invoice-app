<script setup lang="ts">
import AppLinks from '@/Components/AppLinks.vue';
import { computed, onMounted, onUnmounted, ref, watch, type Component } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { DropdownMenuRoot, DropdownMenuTrigger, DropdownMenuPortal, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator } from 'reka-ui';
import {
    BarChart3,
    BookOpen,
    Building2,
    Check,
    ChevronDown,
    ChevronRight,
    CircleAlert,
    Eye,
    FileSignature,
    FileText,
    History,
    Keyboard,
    Repeat,
    Trash2,
    LayoutDashboard,
    LogOut,
    PanelLeft,
    Plus,
    Receipt,
    Search,
    Shield,
    Sparkles,
    User,
    Users,
    UsersRound,
    X,
    Sun,
    Moon,
    Monitor,
} from 'lucide-vue-next';
import InvoLeafLogo from '@/Components/InvoLeafLogo.vue';
import InvoLeafMark from '@/Components/InvoLeafMark.vue';
import Avatar from '@/Components/ui/Avatar.vue';
import Modal from '@/Components/ui/Modal.vue';
import Toaster from '@/Components/ui/Toaster.vue';
import CommandPalette from '@/Components/ui/CommandPalette.vue';
import ConfirmPasswordModal from '@/Components/ui/ConfirmPasswordModal.vue';
import TeamSwitcher from '@/Components/team/TeamSwitcher.vue';
import IdleTimeout from '@/Components/ui/IdleTimeout.vue';
import GuestImportPrompt from '@/Components/guest/GuestImportPrompt.vue';
import ProBadge from '@/Components/plan/ProBadge.vue';
import PlanBanner from '@/Components/plan/PlanBanner.vue';
import UpgradeDialog from '@/Components/plan/UpgradeDialog.vue';
import { isShortcut, keyLabel } from '@/lib/keys';
import { openUpgrade } from '@/lib/plan';
import type { Feature } from '@/types';
import { roleLabels, useCan } from '@/lib/can';
import { initials } from '@/lib/utils';
import { themeOptions, useTheme } from '@/lib/theme';
import { toast } from '@/lib/toast';
import { dashboard, logout, pricing } from '@/routes';
import activityRoutes from '@/routes/activity';
import businessRoutes from '@/routes/business';
import planBillingRoutes from '@/routes/billing';
import clientsRoutes from '@/routes/clients';
import currentTeamRoutes from '@/routes/current-team';
import estimatesRoutes from '@/routes/estimates';
import expensesRoutes from '@/routes/expenses';
import invoicesRoutes from '@/routes/invoices';
import productsRoutes from '@/routes/products';
import profileRoutes from '@/routes/profile';
import recurringRoutes from '@/routes/recurring';
import reportsRoutes from '@/routes/reports';
import teamRoutes from '@/routes/team';
import trashRoutes from '@/routes/trash';
import verificationRoutes from '@/routes/verification';

withDefaults(
    defineProps<{
        title: string;
        // [{ label, href? }]; the title is added as the last crumb
        crumbs?: { label: string; href?: string }[];
        subtitle?: string;
        wide?: boolean;
        // Phones: a long line under the title gets the whole width, the button goes below it
        longIntro?: boolean;
        // One invoice or estimate: on phones the main action comes first, full width
        documentActions?: boolean;
        // Hide the page heading row (the page draws its own)
        bare?: boolean;
    }>(),
    { crumbs: () => [] },
);

const page = usePage();
// Creating or editing an invoice or estimate: the save bar sits above the tab bar, so the round New button steps aside (#104)
const editingDocument = computed(() => /^(Invoices|Estimates)\/(Create|Edit)$/.test(page.component));
const user = computed(() => page.props.auth.user!);
const overdue = computed(() => page.props.overdueCount ?? 0);
const team = computed(() => page.props.auth.team);
const teams = computed(() => page.props.auth.teams ?? []);
const can = useCan();
const switchTeam = (t: { id: number }) => t.id !== team.value?.id && router.put(currentTeamRoutes.update().url, { team_id: t.id });

// `feature`: a paid feature, marked Pro on the free plan. `locked`: the page itself needs it, so on the free
// plan the item opens the upgrade dialog instead (the others still open, to see what was made before).
type NavItem = { label: string; short?: string; href: string; icon: Component; badge?: boolean; feature?: Feature; locked?: boolean; note?: string };
const home: NavItem = { label: 'Dashboard', short: 'Home', href: dashboard().url, icon: LayoutDashboard };
const invoices: NavItem = { label: 'Invoices', short: 'Invoices', href: invoicesRoutes.index().url, icon: FileText, badge: true };
const expenses: NavItem = { label: 'Expenses', short: 'Expenses', href: expensesRoutes.index().url, icon: Receipt, feature: 'expenses' };
// The work, in the side menu (phone: the Me sheet, less what the tab bar has). Settings live in the account menu.
const work: { label?: string; items: NavItem[] }[] = [
    { items: [home] },
    {
        label: 'Sales',
        items: [
            invoices,
            { label: 'Estimates', href: estimatesRoutes.index().url, icon: FileSignature, feature: 'estimates' },
            { label: 'Recurring invoices', href: recurringRoutes.index().url, icon: Repeat, feature: 'recurring' },
            { label: 'Clients', href: clientsRoutes.index().url, icon: Users },
        ],
    },
    {
        label: 'Business',
        items: [
            expenses,
            { label: 'Products & services', href: productsRoutes.index().url, icon: BookOpen },
            { label: 'Reports', href: reportsRoutes.index().url, icon: BarChart3, feature: 'reports', locked: true },
        ],
    },
];
const tabs = [home, invoices, expenses];
const plan = computed(() => page.props.auth.plan);
// Owners manage the plan on Billing; everyone else can compare plans
const planLink = computed(() =>
    can.value.manageTeam ? { label: 'Billing', href: planBillingRoutes.show().url } : { label: 'Pricing', href: pricing().url },
);
const planLabel = computed(() => (!plan.value ? '' : plan.value.onTrial ? 'Trial' : plan.value.name === 'paid' ? 'Pro' : 'Free'));
const account = computed<{ label: string; items: NavItem[] }[]>(() => [
    {
        label: 'Settings',
        items: [
            { label: 'Business settings', href: businessRoutes.edit().url, icon: Building2 },
            { label: 'Team', href: teamRoutes.show().url, icon: UsersRound, feature: 'teams' },
            { ...planLink.value, icon: Sparkles, note: planLabel.value },
        ],
    },
    {
        label: 'Account',
        items: [
            { label: 'Profile', href: profileRoutes.edit().url, icon: User },
            { label: 'Security & sessions', href: profileRoutes.edit().url + '#security', icon: Shield },
            { label: 'Activity', href: activityRoutes.index().url, icon: History },
            { label: 'Trash', href: trashRoutes.index().url, icon: Trash2 },
        ],
    },
]);
const sheetGroups = computed(() => [
    ...work.map((g) => ({ ...g, items: g.items.filter((i) => !tabs.includes(i)) })).filter((g) => g.items.length),
    ...account.value,
]);
const isPro = (item: NavItem) => !!item.feature && plan.value?.features[item.feature] === false;
function onNav(e: MouseEvent, item: NavItem) {
    if (item.locked && isPro(item)) {
        e.preventDefault();
        openUpgrade(item.feature!);
    }
}

// Highlighted when the address is the item's page or one under it (/invoices/12/edit → Invoices)
const isOn = (item: { href: string }) => {
    const path = page.url.split(/[?#]/)[0];
    return path === item.href || path.startsWith(item.href + '/');
};

// ---- Sidebar rail (desktop), remembered per browser ----
const rail = ref(false);
onMounted(() => (rail.value = localStorage.getItem('involeaf-rail') === '1'));
watch(rail, (v) => localStorage.setItem('involeaf-rail', v ? '1' : '0'));

// ---- Phone account sheet ----
const sheet = ref(false);
const palette = ref(false);
const bannerHidden = ref(false);

// ---- Theme ----
const theme = useTheme();
const themeIcons: Record<string, Component> = { light: Sun, dark: Moon, system: Monitor };
const offDevice = theme.onDeviceChange((dark) =>
    toast(`Switched to ${dark ? 'night' : 'day'}.`, { type: 'info', description: 'Following your device setting.' }),
);

const shortcutsOpen = ref(false);
const shortcuts = [
    [keyLabel('K'), 'Search and jump to any page'],
    [keyLabel('S'), 'Save the invoice or estimate you’re editing'],
    [keyLabel('/'), 'Show these shortcuts'],
    ['[', 'Shrink or widen the side menu'],
    ['Esc', 'Close a window or menu'],
];

function onKey(e: KeyboardEvent) {
    if (isShortcut(e, '/')) {
        e.preventDefault();
        shortcutsOpen.value = !shortcutsOpen.value;
        return;
    }
    if (isShortcut(e, 'k')) {
        e.preventDefault();
        palette.value = !palette.value;
        return;
    }
    const active = document.activeElement as HTMLElement | null;
    const typing = /INPUT|TEXTAREA|SELECT/.test(active?.tagName ?? '') || active?.isContentEditable;
    if (e.key === '[' && !typing && !palette.value && window.innerWidth >= 768) rail.value = !rail.value;
    if (e.key === 'Escape') sheet.value = false;
}
const offNav = router.on('navigate', () => (sheet.value = false));
onMounted(() => document.addEventListener('keydown', onKey));

// Filter tabs that don't fit on a phone: keep the chosen one in view
const main = ref<HTMLElement | null>(null);
function showTab(tab: Element | null | undefined, behavior: ScrollBehavior = 'auto') {
    const row = tab?.parentElement;
    if (!tab || !row || row.scrollWidth <= row.clientWidth) return;
    const [t, r] = [tab.getBoundingClientRect(), row.getBoundingClientRect()];
    row.scrollBy({ left: t.left + t.width / 2 - (r.left + r.width / 2), behavior });
}
onMounted(() => main.value?.querySelectorAll('.seg > .on').forEach((tab) => showTab(tab)));
onUnmounted(() => {
    document.removeEventListener('keydown', onKey);
    offNav();
    offDevice();
});

const resending = ref(false);
function resend() {
    resending.value = true;
    router.post(
        verificationRoutes.send().url,
        {},
        {
            preserveScroll: true,
            onSuccess: () => toast('Verification email sent.', { description: `Check ${user.value.email} for the link.` }),
            onFinish: () => (resending.value = false),
        },
    );
}
</script>

<template>
    <Head :title="title" />

    <a href="#main" class="skip-link" @click.prevent="($refs.main as HTMLElement).focus()">Skip to content</a>

    <div class="app-bg grid h-dvh grid-cols-1 md:grid-cols-[auto_minmax(0,1fr)]">
        <!-- Sidebar (tablet and desktop) -->
        <aside
            class="hidden h-dvh flex-col rounded-br-xl canopy transition-[width] duration-(--dur-base) ease-out [view-transition-name:sidebar] md:flex"
            :class="rail ? 'w-[72px]' : 'w-[248px]'"
            aria-label="Main"
        >
            <div class="flex h-16 shrink-0 items-center" :class="rail ? 'justify-center' : 'px-6'">
                <Link :href="dashboard().url" class="block text-foreground" aria-label="InvoLeaf home">
                    <InvoLeafMark v-if="rail" class="h-8 w-8" />
                    <InvoLeafLogo v-else class="h-8 w-auto" />
                </Link>
            </div>
            <div class="px-3 pt-1"><TeamSwitcher :rail="rail" /></div>
            <nav class="min-h-0 flex-1 overflow-y-auto px-3 py-3">
                <div v-for="(g, i) in work" :key="i" class="grid gap-1" :class="rail && i > 0 && 'pt-4'" role="group" :aria-label="g.label">
                    <div v-if="g.label && !rail" class="nav-group" aria-hidden="true">{{ g.label }}</div>
                    <Link
                        v-for="item in g.items"
                        :key="item.href"
                        :href="item.href"
                        class="nav-i"
                        :class="[{ on: isOn(item) }, rail && 'justify-center px-0']"
                        :title="rail ? item.label : undefined"
                        :aria-current="isOn(item) ? 'page' : undefined"
                        @click="onNav($event, item)"
                    >
                        <component :is="item.icon" class="ic" />
                        <template v-if="!rail">
                            <span>{{ item.label }}</span>
                            <ProBadge v-if="isPro(item)" class="ml-auto" />
                            <span v-if="item.badge && overdue" class="ml-auto rounded-sm bg-overdue-bg px-2 text-xs font-medium text-overdue-fg"
                                >{{ overdue }} overdue</span
                            >
                        </template>
                    </Link>
                </div>
            </nav>
            <div class="p-3 pb-4">
                <DropdownMenuRoot>
                    <DropdownMenuTrigger
                        data-test="account-menu"
                        class="flex w-full items-center gap-3 rounded-md p-2 text-left transition-colors hover:bg-muted"
                        :class="rail && 'justify-center'"
                    >
                        <Avatar :name="user.name" />
                        <template v-if="!rail">
                            <span class="min-w-0 flex-1"
                                ><span class="block truncate text-sm font-medium">{{ user.name }}</span
                                ><span class="block truncate text-xs text-muted-foreground">{{ user.email }}</span></span
                            >
                            <ChevronDown class="ic text-muted-foreground" />
                        </template>
                    </DropdownMenuTrigger>
                    <DropdownMenuPortal>
                        <DropdownMenuContent side="top" align="start" :side-offset="8" class="menu me pop">
                            <template v-for="g in account" :key="g.label">
                                <DropdownMenuItem v-for="item in g.items" :key="item.href" as-child
                                    ><Link :href="item.href" class="menu-i" @click="onNav($event, item)"
                                        ><component :is="item.icon" class="ic text-muted-foreground" /><span class="flex-1">{{ item.label }}</span
                                        ><ProBadge v-if="isPro(item)" /><span v-if="item.note" class="text-xs text-muted-foreground">{{
                                            item.note
                                        }}</span></Link
                                    ></DropdownMenuItem
                                >
                                <DropdownMenuSeparator class="my-1 h-px bg-border" />
                            </template>
                            <DropdownMenuItem v-for="o in themeOptions" :key="o.value" class="menu-i" @select.prevent="theme.set(o.value)"
                                ><component :is="themeIcons[o.value]" class="ic text-muted-foreground" /><span class="flex-1">{{ o.label }}</span
                                ><Check v-if="theme.pref.value === o.value" class="ic text-highlight"
                            /></DropdownMenuItem>
                            <DropdownMenuSeparator class="my-1 h-px bg-border" />
                            <DropdownMenuItem class="menu-i" @select="shortcutsOpen = true"
                                ><Keyboard class="ic text-muted-foreground" /><span class="flex-1">Keyboard shortcuts</span
                                ><kbd class="text-xs text-muted-foreground">{{ keyLabel('/') }}</kbd></DropdownMenuItem
                            >
                            <DropdownMenuSeparator class="my-1 h-px bg-border" />
                            <DropdownMenuItem as-child
                                ><Link :href="logout().url" method="post" as="button" class="menu-i"
                                    ><LogOut class="ic text-muted-foreground" />Sign out</Link
                                ></DropdownMenuItem
                            >
                            <AppLinks class="px-3 pt-2 pb-1" />
                        </DropdownMenuContent>
                    </DropdownMenuPortal>
                </DropdownMenuRoot>
            </div>
        </aside>

        <!-- Main column -->
        <div class="app-sky flex h-dvh min-w-0 flex-col overflow-hidden">
            <header
                class="relative z-sticky flex h-14 shrink-0 items-center gap-3 px-4 [view-transition-name:topbar] max-md:rounded-br-xl max-md:canopy sm:px-8 md:h-16"
            >
                <Link :href="dashboard().url" class="relative h-8 w-8 shrink-0 md:hidden" aria-label="InvoLeaf home"
                    ><InvoLeafMark class="h-full w-full"
                /></Link>
                <button
                    type="button"
                    class="btn-icon relative hidden shrink-0 md:inline-flex"
                    :aria-label="rail ? 'Expand sidebar' : 'Collapse sidebar'"
                    :aria-pressed="rail"
                    title="Collapse sidebar ([)"
                    @click="rail = !rail"
                >
                    <PanelLeft class="ic" />
                </button>
                <!-- Only on pages inside another: a lone crumb would repeat the title below (Dashboard / Dashboard) -->
                <ol v-if="crumbs.length" class="relative hidden min-w-0 items-center gap-2 text-sm text-muted-foreground md:flex">
                    <template v-for="c in crumbs" :key="c.label">
                        <li class="shrink-0">
                            <Link v-if="c.href" :href="c.href" class="hover:text-foreground">{{ c.label }}</Link><span v-else>{{ c.label }}</span>
                        </li>
                        <li aria-hidden="true">/</li>
                    </template>
                    <li class="truncate font-medium text-foreground" aria-current="page">{{ title }}</li>
                </ol>
                <!-- The phone's title, beside the logo on one row (#153); the page's one h1 is below, read out but not shown on phones (#150) -->
                <div class="app-title relative min-w-0 flex-1 truncate text-2xl! md:hidden" aria-hidden="true">
                    {{ title }}
                </div>
                <!-- Beside breadcrumbs there's no room for the wide search on a tablet, so it's the icon, as on phones -->
                <button
                    type="button"
                    class="hdr-search relative ml-auto hidden h-10 w-full max-w-xs min-w-44 items-center gap-2 rounded-full px-4 text-sm"
                    :class="crumbs.length ? 'lg:flex' : 'md:flex'"
                    :aria-label="`Search (${keyLabel('K')})`"
                    data-test="search"
                    @click="palette = true"
                >
                    <Search class="ic" /><span class="truncate">Search invoices, clients…</span
                    ><kbd class="ml-auto hidden rounded-sm border border-border px-2 text-xs lg:block">{{ keyLabel('K') }}</kbd>
                </button>
                <button
                    type="button"
                    class="btn-icon relative -mr-2 shrink-0 md:mr-0 md:ml-auto"
                    :class="crumbs.length ? 'lg:hidden' : 'md:hidden'"
                    aria-label="Search"
                    @click="palette = true"
                >
                    <Search class="ic-md" />
                </button>
                <Link v-if="can.edit" :href="invoicesRoutes.create().url" class="btn-primary relative hidden shrink-0 md:inline-flex"
                    ><Plus class="ic" />New invoice</Link
                >
            </header>

            <div
                v-if="user && !user.email_verified_at && !bannerHidden"
                class="flex items-center gap-3 bg-primary-soft px-4 py-3 text-sm text-primary-soft-foreground lg:px-6"
            >
                <CircleAlert class="ic" />
                <span class="flex-1"
                    >Verify your email to send invoices.
                    <button type="button" class="font-medium underline underline-offset-2" :disabled="resending" @click="resend">
                        Resend link
                    </button></span
                >
                <button type="button" class="btn-icon h-8 w-8 text-current" aria-label="Dismiss" @click="bannerHidden = true">
                    <X class="ic" />
                </button>
            </div>

            <PlanBanner />

            <div v-if="team && !can.edit" class="flex items-center gap-3 bg-muted px-4 py-3 text-sm text-muted-foreground lg:px-6">
                <Eye class="ic" />
                <span
                    >You’re viewing <strong class="font-medium text-foreground">{{ team.name }}</strong> as a viewer. Ask the owner if you need to
                    make changes.</span
                >
            </div>

            <main
                id="main"
                ref="main"
                class="min-h-0 flex-1 overflow-y-auto"
                scroll-region
                tabindex="-1"
                @click="showTab(($event.target as Element).closest('.seg > button'), 'smooth')"
            >
                <div class="mx-auto px-4 pt-4 pb-28 sm:px-8 md:pt-6 md:pb-8 lg:pt-8" :class="wide ? 'max-w-7xl' : 'max-w-6xl'">
                    <div
                        v-if="!bare"
                        class="rise mb-6 flex flex-wrap items-end justify-between gap-4 max-md:mb-4 max-md:items-center"
                        :class="{ 'long-intro': longIntro }"
                        style="--i: 0"
                    >
                        <div class="min-w-0 max-md:flex-1 max-md:basis-32">
                            <h1 class="app-title max-md:sr-only">{{ title }}</h1>
                            <p v-if="subtitle || $slots.subtitle" class="mt-1 text-sm text-muted-foreground">
                                <slot name="subtitle">{{ subtitle }}</slot>
                            </p>
                        </div>
                        <div v-if="$slots.actions" class="flex flex-wrap gap-2" :class="{ acts: documentActions }"><slot name="actions" /></div>
                    </div>
                    <!-- No footer in the app (#173): its links, the version and day/night are in the account menu and the Me sheet -->
                    <slot />
                </div>
            </main>
        </div>

        <!-- Bottom tab bar (phone) -->
        <nav
            class="tabbar fixed inset-x-0 bottom-0 z-nav grid items-end px-2 [view-transition-name:tabbar] md:hidden"
            :class="can.edit && !editingDocument ? 'grid-cols-5' : 'grid-cols-4'"
            aria-label="Main"
        >
            <Link
                v-for="item in tabs.slice(0, 2)"
                :key="item.href"
                :href="item.href"
                class="tab relative"
                :class="{ on: isOn(item) && !sheet }"
                :aria-current="isOn(item) ? 'page' : undefined"
            >
                <span class="pill"><component :is="item.icon" class="ic-md" /></span>{{ item.short }}
                <span
                    v-if="item.badge && overdue"
                    class="absolute top-1 right-[calc(50%-24px)] grid h-4 min-w-4 place-items-center rounded-full bg-destructive px-1 text-xs font-semibold text-white dark:text-navy"
                    >{{ overdue }}</span
                >
            </Link>
            <div v-if="can.edit && !editingDocument" class="grid justify-items-center">
                <Link :href="invoicesRoutes.create().url" class="fab" aria-label="New invoice"><Plus class="ic-lg" /></Link>
                <span class="pt-1 pb-1 text-xs font-medium text-muted-foreground">New</span>
            </div>
            <Link :href="tabs[2].href" class="tab" :class="{ on: isOn(tabs[2]) && !sheet }" :aria-current="isOn(tabs[2]) ? 'page' : undefined"
                ><span class="pill"><component :is="tabs[2].icon" class="ic-md" /></span>{{ tabs[2].short }}</Link
            >
            <button type="button" class="tab" :class="{ on: sheet }" aria-haspopup="dialog" :aria-expanded="sheet" @click="sheet = !sheet">
                <span class="pill"><Avatar :name="user.name" size="h-6 w-6 text-xs" /></span>Me
            </button>
        </nav>

        <!-- Account sheet (phone) -->
        <Transition
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
            enter-active-class="transition-opacity duration-(--dur-base)"
            leave-active-class="transition-opacity duration-(--dur-base)"
        >
            <div v-if="sheet" class="fixed inset-0 z-overlay bg-backdrop md:hidden" @click="sheet = false"></div>
        </Transition>
        <Transition
            enter-from-class="translate-y-full"
            leave-to-class="translate-y-full"
            enter-active-class="transition-transform duration-(--dur-slow) ease-out"
            leave-active-class="transition-transform duration-(--dur-base)"
        >
            <section
                v-if="sheet"
                class="fixed inset-x-0 bottom-0 z-overlay max-h-[88dvh] overflow-y-auto overscroll-contain rounded-t-xl bg-card px-4 pt-3 pb-[max(20px,env(safe-area-inset-bottom))] md:hidden"
                style="box-shadow: var(--shadow-lg)"
                role="dialog"
                aria-modal="true"
                aria-label="Me"
            >
                <div class="mx-auto mb-4 h-2 w-10 rounded-full bg-input"></div>
                <div class="mb-4 flex items-center gap-3">
                    <Avatar :name="user.name" size="h-12 w-12 text-lg" />
                    <div class="min-w-0">
                        <div class="truncate font-semibold">{{ user.name }}</div>
                        <div class="truncate text-sm text-muted-foreground">{{ user.email }}</div>
                    </div>
                </div>
                <template v-if="teams.length">
                    <div class="mb-2 text-xs font-medium text-muted-foreground">Team</div>
                    <div class="well mb-4 overflow-hidden">
                        <button
                            v-for="t in teams"
                            :key="t.id"
                            type="button"
                            class="flex w-full items-center gap-3 px-4 py-3 text-left text-sm transition-colors hover:bg-pill-hover"
                            @click="switchTeam(t)"
                        >
                            <span
                                class="grid h-8 w-8 shrink-0 place-items-center rounded-sm text-xs font-semibold"
                                :class="t.id === team?.id ? 'bg-primary text-primary-foreground' : 'bg-muted'"
                                >{{ initials(t.name) }}</span
                            >
                            <span class="min-w-0 flex-1"
                                ><span class="block truncate font-medium">{{ t.name }}</span
                                ><span class="block text-xs text-muted-foreground">{{ roleLabels[t.role] }}</span></span
                            >
                            <Check v-if="t.id === team?.id" class="ic text-primary" />
                        </button>
                    </div>
                </template>
                <template v-for="g in sheetGroups" :key="g.label">
                    <div class="mb-2 text-xs font-medium text-muted-foreground">{{ g.label }}</div>
                    <div class="well mb-4 overflow-hidden">
                        <Link
                            v-for="item in g.items"
                            :key="item.href"
                            :href="item.href"
                            class="flex items-center gap-3 px-4 py-3 text-sm transition-colors hover:bg-pill-hover"
                            @click="onNav($event, item)"
                            ><component :is="item.icon" class="ic text-muted-foreground" /><span class="flex-1">{{ item.label }}</span
                            ><ProBadge v-if="isPro(item)" /><span v-if="item.note" class="text-xs text-muted-foreground">{{ item.note }}</span
                            ><ChevronRight class="ic text-muted-foreground"
                        /></Link>
                    </div>
                </template>
                <div class="mt-4 mb-2 text-xs font-medium text-muted-foreground">Appearance</div>
                <div class="grid grid-cols-3 gap-1 rounded-md bg-pill p-1 text-sm">
                    <button
                        v-for="o in themeOptions"
                        :key="o.value"
                        type="button"
                        class="flex items-center justify-center gap-2 rounded-sm py-2"
                        :class="theme.pref.value === o.value ? 'bg-highlight font-medium text-highlight-foreground' : 'text-muted-foreground'"
                        :aria-pressed="theme.pref.value === o.value"
                        @click="theme.set(o.value)"
                    >
                        <component :is="themeIcons[o.value]" class="ic" />{{ o.short }}
                    </button>
                </div>
                <p class="mt-2 text-xs text-muted-foreground">
                    Your device is set to {{ theme.deviceDark.value ? 'dark' : 'light' }} mode{{
                        theme.pref.value === 'system' ? ', so InvoLeaf follows it.' : '. Your choice is saved to your account.'
                    }}
                </p>
                <Link :href="logout().url" method="post" as="button" class="btn-secondary mt-4 w-full text-destructive"
                    ><LogOut class="ic" />Sign out</Link
                >
                <AppLinks class="mt-4 justify-center" />
            </section>
        </Transition>

        <Modal v-model:open="shortcutsOpen" title="Keyboard shortcuts">
            <dl class="grid gap-3 text-sm">
                <div v-for="[keys, does] in shortcuts" :key="keys" class="flex items-center justify-between gap-4">
                    <dt>{{ does }}</dt>
                    <dd>
                        <kbd class="rounded-sm border border-border px-2 py-1 text-xs">{{ keys }}</kbd>
                    </dd>
                </div>
            </dl>
        </Modal>
        <CommandPalette v-model:open="palette" />
        <ConfirmPasswordModal />
        <IdleTimeout />
        <GuestImportPrompt />
        <UpgradeDialog />
        <Toaster />
    </div>
</template>
