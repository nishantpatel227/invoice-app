<script setup lang="ts">
import AppFooter from '@/Components/AppFooter.vue';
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
import Toaster from '@/Components/ui/Toaster.vue';
import CommandPalette from '@/Components/ui/CommandPalette.vue';
import ThemeSwitch from '@/Components/ui/ThemeSwitch.vue';
import ConfirmPasswordModal from '@/Components/ui/ConfirmPasswordModal.vue';
import TeamSwitcher from '@/Components/team/TeamSwitcher.vue';
import IdleTimeout from '@/Components/ui/IdleTimeout.vue';
import GuestImportPrompt from '@/Components/guest/GuestImportPrompt.vue';
import ProBadge from '@/Components/plan/ProBadge.vue';
import PlanBanner from '@/Components/plan/PlanBanner.vue';
import UpgradeDialog from '@/Components/plan/UpgradeDialog.vue';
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
        // Hide the page heading row (the page draws its own)
        bare?: boolean;
    }>(),
    { crumbs: () => [] },
);

const page = usePage();
const user = computed(() => page.props.auth.user!);
const overdue = computed(() => page.props.overdueCount ?? 0);
const team = computed(() => page.props.auth.team);
const teams = computed(() => page.props.auth.teams ?? []);
const can = useCan();
const switchTeam = (t: { id: number }) => t.id !== team.value?.id && router.put(currentTeamRoutes.update().url, { team_id: t.id });

// `feature`: a paid feature, marked Pro on the free plan. `locked`: the page itself needs it, so on the free
// plan the item opens the upgrade dialog instead (the others still open, to see what was made before).
type NavItem = { label: string; short?: string; href: string; icon: Component; badge?: boolean; feature?: Feature; locked?: boolean };
// Kept to what's used every day. Everything else is one click away in the account menu (phone: the Me sheet).
const nav: NavItem[] = [
    { label: 'Dashboard', short: 'Home', href: dashboard().url, icon: LayoutDashboard },
    { label: 'Invoices', short: 'Invoices', href: invoicesRoutes.index().url, icon: FileText, badge: true },
    { label: 'Expenses', short: 'Expenses', href: expensesRoutes.index().url, icon: Receipt, feature: 'expenses' },
    { label: 'Clients', short: 'Clients', href: clientsRoutes.index().url, icon: Users, feature: 'clients' },
];
const tools: NavItem[] = [
    { label: 'Estimates', href: estimatesRoutes.index().url, icon: FileSignature, feature: 'estimates' },
    { label: 'Recurring', href: recurringRoutes.index().url, icon: Repeat, feature: 'recurring' },
    { label: 'Reports', href: reportsRoutes.index().url, icon: BarChart3, feature: 'reports', locked: true },
    { label: 'Products & services', href: productsRoutes.index().url, icon: BookOpen, feature: 'products' },
];
const settings: NavItem[] = [
    { label: 'Business settings', href: businessRoutes.edit().url, icon: Building2 },
    { label: 'Team', href: teamRoutes.show().url, icon: UsersRound, feature: 'teams' },
    { label: 'Activity', href: activityRoutes.index().url, icon: History },
    { label: 'Trash', href: trashRoutes.index().url, icon: Trash2 },
];
const plan = computed(() => page.props.auth.plan);
// Owners manage the plan on Billing; everyone else can compare plans
const planLink = computed(() =>
    can.value.manageTeam ? { label: 'Plan & billing', href: planBillingRoutes.show().url } : { label: 'Plan & pricing', href: pricing().url },
);
const planLabel = computed(() => (!plan.value ? '' : plan.value.onTrial ? 'Trial' : plan.value.name === 'paid' ? 'Paid' : 'Free'));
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
    toast(`Switched to ${dark ? 'night' : 'day'} mode`, { type: 'info', description: 'Following your device setting.' }),
);

function onKey(e: KeyboardEvent) {
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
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
            onSuccess: () => toast('Verification email sent', { description: `Check ${user.value.email} for the link.` }),
            onFinish: () => (resending.value = false),
        },
    );
}
</script>

<template>
    <Head :title="title" />

    <div class="grid h-dvh grid-cols-1 md:grid-cols-[auto_minmax(0,1fr)]">
        <!-- Sidebar (tablet and desktop) -->
        <aside
            class="hidden h-dvh flex-col canopy transition-[width] duration-250 ease-[cubic-bezier(.22,1,.36,1)] [view-transition-name:sidebar] md:flex"
            :class="rail ? 'w-[72px]' : 'w-[248px]'"
            aria-label="Main"
        >
            <div class="flex h-16 shrink-0 items-center" :class="rail ? 'justify-center' : 'px-5'">
                <Link :href="dashboard().url" class="block text-foreground" aria-label="InvoLeaf home">
                    <InvoLeafMark v-if="rail" class="h-8 w-8" />
                    <InvoLeafLogo v-else class="h-7 w-auto" />
                </Link>
            </div>
            <div class="px-3 pt-1"><TeamSwitcher :rail="rail" /></div>
            <nav class="grid gap-1 px-3 py-3">
                <Link
                    v-for="item in nav"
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
                        <span v-if="item.badge && overdue" class="ml-auto rounded-full bg-(--overdue-bg) px-2 text-xs font-medium text-(--overdue-fg)"
                            >{{ overdue }} overdue</span
                        >
                    </template>
                </Link>
            </nav>
            <div class="mt-auto border-t border-border p-3">
                <DropdownMenuRoot>
                    <DropdownMenuTrigger
                        data-test="account-menu"
                        class="flex w-full items-center gap-3 rounded-lg p-2 text-left transition-colors hover:bg-muted"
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
                        <DropdownMenuContent side="top" align="start" :side-offset="8" class="menu pop w-64">
                            <DropdownMenuItem v-for="item in tools" :key="item.href" as-child
                                ><Link :href="item.href" class="menu-i" @click="onNav($event, item)"
                                    ><component :is="item.icon" class="ic text-muted-foreground" /><span class="flex-1">{{ item.label }}</span
                                    ><ProBadge v-if="isPro(item)" /></Link
                            ></DropdownMenuItem>
                            <DropdownMenuSeparator class="my-1 h-px bg-border" />
                            <DropdownMenuItem as-child
                                ><Link :href="profileRoutes.edit().url" class="menu-i"
                                    ><User class="ic text-muted-foreground" />Profile</Link
                                ></DropdownMenuItem
                            >
                            <DropdownMenuItem as-child
                                ><Link :href="profileRoutes.edit().url + '#security'" class="menu-i"
                                    ><Shield class="ic text-muted-foreground" />Security &amp; sessions</Link
                                ></DropdownMenuItem
                            >
                            <DropdownMenuItem as-child
                                ><Link :href="planLink.href" class="menu-i"
                                    ><Sparkles class="ic text-muted-foreground" />{{ planLink.label
                                    }}<span class="ml-auto text-xs text-muted-foreground">{{ planLabel }}</span></Link
                                ></DropdownMenuItem
                            >
                            <DropdownMenuItem v-for="item in settings" :key="item.href" as-child
                                ><Link :href="item.href" class="menu-i" @click="onNav($event, item)"
                                    ><component :is="item.icon" class="ic text-muted-foreground" /><span class="flex-1">{{ item.label }}</span
                                    ><ProBadge v-if="isPro(item)" /></Link
                            ></DropdownMenuItem>
                            <DropdownMenuItem class="menu-i" @select="theme.set('system')"
                                ><Monitor class="ic text-muted-foreground" /><span class="flex-1">Match device day/night</span
                                ><Check v-if="theme.pref.value === 'system'" class="ic text-primary"
                            /></DropdownMenuItem>
                            <DropdownMenuSeparator class="my-1 h-px bg-border" />
                            <DropdownMenuItem as-child
                                ><Link :href="logout().url" method="post" as="button" class="menu-i"
                                    ><LogOut class="ic text-muted-foreground" />Sign out</Link
                                ></DropdownMenuItem
                            >
                        </DropdownMenuContent>
                    </DropdownMenuPortal>
                </DropdownMenuRoot>
            </div>
        </aside>

        <!-- Main column -->
        <div class="app-bg flex h-dvh min-w-0 flex-col overflow-hidden">
            <header
                class="relative z-10 flex shrink-0 flex-wrap items-center gap-2 px-4 pt-3 pb-4 [view-transition-name:topbar] max-md:rounded-b-3xl max-md:canopy md:h-16 md:flex-nowrap md:py-0 lg:px-6"
            >
                <Link :href="dashboard().url" class="relative h-7 w-7 md:hidden" aria-label="InvoLeaf home"
                    ><InvoLeafMark class="h-full w-full"
                /></Link>
                <button
                    type="button"
                    class="btn-icon relative hidden md:inline-flex"
                    :aria-label="rail ? 'Expand sidebar' : 'Collapse sidebar'"
                    :aria-pressed="rail"
                    title="Collapse sidebar ([)"
                    @click="rail = !rail"
                >
                    <PanelLeft class="ic" />
                </button>
                <ol class="relative hidden min-w-0 items-center gap-2 text-sm text-muted-foreground md:flex">
                    <template v-for="c in crumbs" :key="c.label">
                        <li>
                            <Link v-if="c.href" :href="c.href" class="hover:text-foreground">{{ c.label }}</Link><span v-else>{{ c.label }}</span>
                        </li>
                        <li aria-hidden="true">/</li>
                    </template>
                    <li class="truncate font-medium text-foreground" aria-current="page">{{ title }}</li>
                </ol>
                <h1 class="relative order-3 mt-1.5 basis-full truncate text-[28px] leading-tight font-semibold tracking-tight md:hidden">
                    {{ title }}
                </h1>
                <button
                    type="button"
                    class="hdr-search relative ml-auto hidden h-9 w-full max-w-xs items-center gap-2 rounded-lg px-3 text-sm md:flex"
                    aria-label="Search (Command K)"
                    @click="palette = true"
                >
                    <Search class="ic" />Search invoices, clients…<kbd class="ml-auto rounded border border-border px-1.5 text-[11px]">⌘K</kbd>
                </button>
                <button type="button" class="btn-icon relative ml-auto md:hidden" aria-label="Search" @click="palette = true">
                    <Search class="h-5 w-5" />
                </button>
                <ThemeSwitch />
                <Link v-if="can.edit" :href="invoicesRoutes.create().url" class="btn-primary cta relative hidden md:inline-flex"
                    ><Plus class="ic" />New invoice</Link
                >
            </header>

            <div
                v-if="user && !user.email_verified_at && !bannerHidden"
                class="flex items-center gap-3 border-b border-border bg-primary-soft px-4 py-2.5 text-sm text-primary-soft-foreground lg:px-6"
            >
                <CircleAlert class="ic" />
                <span class="flex-1"
                    >Verify your email to send invoices.
                    <button type="button" class="font-medium underline underline-offset-2" :disabled="resending" @click="resend">
                        Resend link
                    </button></span
                >
                <button type="button" class="btn-icon h-7 w-7 text-current" aria-label="Dismiss" @click="bannerHidden = true">
                    <X class="ic" />
                </button>
            </div>

            <PlanBanner />

            <div
                v-if="team && !can.edit"
                class="flex items-center gap-3 border-b border-border bg-muted px-4 py-2.5 text-sm text-muted-foreground lg:px-6"
            >
                <Eye class="ic shrink-0" />
                <span
                    >You’re viewing <strong class="font-medium text-foreground">{{ team.name }}</strong> as a viewer. Ask the owner if you need to
                    make changes.</span
                >
            </div>

            <main class="min-h-0 flex-1 overflow-y-auto" id="main" scroll-region tabindex="-1">
                <div class="mx-auto p-4 pb-28 md:p-6 md:pb-8 lg:p-8" :class="wide ? 'max-w-7xl' : 'max-w-6xl'">
                    <div v-if="!bare" class="rise mb-6 flex flex-wrap items-end justify-between gap-4" style="--i: 0">
                        <div class="min-w-0">
                            <h2 class="hidden text-2xl font-semibold tracking-tight md:block">{{ title }}</h2>
                            <p v-if="subtitle || $slots.subtitle" class="mt-1 text-sm text-muted-foreground">
                                <slot name="subtitle">{{ subtitle }}</slot>
                            </p>
                        </div>
                        <div v-if="$slots.actions" class="flex flex-wrap gap-2"><slot name="actions" /></div>
                    </div>
                    <slot />
                    <AppFooter class="mt-12" />
                </div>
            </main>
        </div>

        <!-- Bottom tab bar (phone) -->
        <nav
            class="tabbar fixed inset-x-0 bottom-0 z-30 grid items-end border-t border-border px-2 [view-transition-name:tabbar] md:hidden"
            :class="can.edit ? 'grid-cols-5' : 'grid-cols-4'"
            aria-label="Main"
        >
            <Link
                v-for="item in nav.slice(0, 2)"
                :key="item.href"
                :href="item.href"
                class="tab relative"
                :class="{ on: isOn(item) && !sheet }"
                :aria-current="isOn(item) ? 'page' : undefined"
            >
                <span class="pill"><component :is="item.icon" class="h-5 w-5" /></span>{{ item.short }}
                <span
                    v-if="item.badge && overdue"
                    class="absolute top-1 right-[calc(50%-24px)] grid h-4 min-w-4 place-items-center rounded-full bg-destructive px-1 text-[10px] font-semibold text-white dark:text-[#1f2a25]"
                    >{{ overdue }}</span
                >
            </Link>
            <div v-if="can.edit" class="grid justify-items-center">
                <Link :href="invoicesRoutes.create().url" class="fab" aria-label="New invoice"><Plus class="h-6 w-6" /></Link>
                <span class="pt-1 pb-1 text-[11px] font-medium text-muted-foreground">New</span>
            </div>
            <Link :href="nav[2].href" class="tab" :class="{ on: isOn(nav[2]) && !sheet }" :aria-current="isOn(nav[2]) ? 'page' : undefined"
                ><span class="pill"><component :is="nav[2].icon" class="h-5 w-5" /></span>{{ nav[2].short }}</Link
            >
            <button type="button" class="tab" :class="{ on: sheet }" aria-haspopup="dialog" :aria-expanded="sheet" @click="sheet = !sheet">
                <span class="pill"><Avatar :name="user.name" size="h-6 w-6 text-[11px]" /></span>Me
            </button>
        </nav>

        <!-- Account sheet (phone) -->
        <Transition
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
            enter-active-class="transition-opacity duration-250"
            leave-active-class="transition-opacity duration-250"
        >
            <div v-if="sheet" class="fixed inset-0 z-40 bg-black/45 md:hidden" @click="sheet = false"></div>
        </Transition>
        <Transition
            enter-from-class="translate-y-full"
            leave-to-class="translate-y-full"
            enter-active-class="transition-transform duration-450 ease-[cubic-bezier(.22,1,.36,1)]"
            leave-active-class="transition-transform duration-250"
        >
            <section
                v-if="sheet"
                class="fixed inset-x-0 bottom-0 z-41 max-h-[88dvh] overflow-y-auto overscroll-contain rounded-t-3xl bg-card px-4 pt-2.5 pb-[max(20px,env(safe-area-inset-bottom))] md:hidden"
                style="box-shadow: var(--shadow-lg)"
                role="dialog"
                aria-modal="true"
                aria-label="Me"
            >
                <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-input"></div>
                <div class="mb-4 flex items-center gap-3">
                    <Avatar :name="user.name" size="h-12 w-12 text-lg" />
                    <div class="min-w-0">
                        <div class="truncate font-semibold">{{ user.name }}</div>
                        <div class="truncate text-sm text-muted-foreground">{{ user.email }}</div>
                    </div>
                </div>
                <template v-if="teams.length">
                    <div class="mb-2 text-xs font-medium text-muted-foreground">Team</div>
                    <div class="mb-4 overflow-hidden rounded-xl border border-border">
                        <button
                            v-for="(t, i) in teams"
                            :key="t.id"
                            type="button"
                            class="flex w-full items-center gap-3 px-4 py-3 text-left text-sm transition-colors hover:bg-muted"
                            :class="i > 0 && 'border-t border-border'"
                            @click="switchTeam(t)"
                        >
                            <span
                                class="grid h-7 w-7 shrink-0 place-items-center rounded-md text-[11px] font-semibold"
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
                <div class="mb-4 overflow-hidden rounded-xl border border-border">
                    <Link
                        v-for="(item, i) in [nav[3], ...tools]"
                        :key="item.href"
                        :href="item.href"
                        class="flex items-center gap-3 px-4 py-3 text-sm transition-colors hover:bg-muted"
                        :class="i > 0 && 'border-t border-border'"
                        @click="onNav($event, item)"
                        ><component :is="item.icon" class="ic text-muted-foreground" /><span class="flex-1">{{ item.label }}</span
                        ><ProBadge v-if="isPro(item)" /><ChevronRight class="ic text-muted-foreground"
                    /></Link>
                </div>
                <div class="overflow-hidden rounded-xl border border-border">
                    <Link :href="profileRoutes.edit().url" class="flex items-center gap-3 px-4 py-3 text-sm transition-colors hover:bg-muted"
                        ><User class="ic text-muted-foreground" /><span class="flex-1">Profile</span><ChevronRight class="ic text-muted-foreground"
                    /></Link>
                    <Link
                        :href="profileRoutes.edit().url + '#security'"
                        class="flex items-center gap-3 border-t border-border px-4 py-3 text-sm transition-colors hover:bg-muted"
                        ><Shield class="ic text-muted-foreground" /><span class="flex-1">Security &amp; sessions</span
                        ><ChevronRight class="ic text-muted-foreground"
                    /></Link>
                    <Link
                        :href="planLink.href"
                        class="flex items-center gap-3 border-t border-border px-4 py-3 text-sm transition-colors hover:bg-muted"
                        ><Sparkles class="ic text-muted-foreground" /><span class="flex-1">{{ planLink.label }}</span
                        ><span class="text-xs text-muted-foreground">{{ planLabel }}</span
                        ><ChevronRight class="ic text-muted-foreground"
                    /></Link>
                    <Link
                        v-for="item in settings"
                        :key="item.href"
                        :href="item.href"
                        class="flex items-center gap-3 border-t border-border px-4 py-3 text-sm transition-colors hover:bg-muted"
                        @click="onNav($event, item)"
                        ><component :is="item.icon" class="ic text-muted-foreground" /><span class="flex-1">{{ item.label }}</span
                        ><ProBadge v-if="isPro(item)" /><ChevronRight class="ic text-muted-foreground"
                    /></Link>
                </div>
                <div class="mt-4 mb-2 text-xs font-medium text-muted-foreground">Appearance</div>
                <div class="grid grid-cols-3 gap-1 rounded-xl bg-muted p-1 text-sm">
                    <button
                        v-for="o in themeOptions"
                        :key="o.value"
                        type="button"
                        class="flex items-center justify-center gap-1.5 rounded-lg py-2"
                        :class="theme.pref.value === o.value ? 'bg-card font-medium shadow-sm' : 'text-muted-foreground'"
                        :aria-pressed="theme.pref.value === o.value"
                        @click="theme.set(o.value)"
                    >
                        <component :is="themeIcons[o.value]" class="ic" />{{ o.short }}
                    </button>
                </div>
                <p class="mt-2 text-xs text-muted-foreground">
                    Your device is set to {{ theme.deviceDark.value ? 'dark' : 'light' }} mode{{
                        theme.pref.value === 'system' ? ', so InvoLeaf follows it.' : '.'
                    }}
                </p>
                <Link :href="logout().url" method="post" as="button" class="btn-secondary mt-4 w-full text-destructive"
                    ><LogOut class="ic" />Sign out</Link
                >
            </section>
        </Transition>

        <CommandPalette v-model:open="palette" />
        <ConfirmPasswordModal />
        <IdleTimeout />
        <GuestImportPrompt />
        <UpgradeDialog />
        <Toaster />
    </div>
</template>
