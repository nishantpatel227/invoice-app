import { theme as themeRoute } from '@/routes/preferences';
import axios from 'axios';
import { computed, ref } from 'vue';
import { toast } from './toast';

// Day / Night / Match device. The first paint is set by a script in app.blade.php, which leaves the choice and where it
// lives on <html>: signed in, it's saved on the account and follows the person to every device; otherwise the page follows
// the device and a tap only lasts for this visit (sessionStorage, nothing kept for later visits).
export type ThemePref = 'light' | 'dark' | 'system';
type Store = 'account' | 'visit';

const KEY = 'involeaf-theme';
const root = typeof document !== 'undefined' ? document.documentElement : null;
const mq = typeof window !== 'undefined' ? window.matchMedia('(prefers-color-scheme: dark)') : null;

const valid = (value: unknown): ThemePref => (value === 'light' || value === 'dark' ? value : 'system');

const pref = ref<ThemePref>(valid(root?.dataset.themePref));
const store = ref<Store>(root?.dataset.themeStore === 'account' ? 'account' : 'visit');
const deviceDark = ref(mq?.matches ?? false);
const listeners = new Set<(dark: boolean) => void>();

function apply() {
    if (!root) return;
    const dark = pref.value === 'dark' || (pref.value === 'system' && deviceDark.value);
    root.dataset.theme = dark ? 'dark' : 'light';
    root.dataset.themePref = pref.value;
    root.dataset.themeStore = store.value;
    paintBrowserBar();
}

/**
 * The phone browser's bar takes the colour at the top of the page (the navy bar in the app, the sky on public pages),
 * day and night (#134). Runs after each theme change and page visit, once the page has painted.
 */
export function paintBrowserBar() {
    if (typeof window === 'undefined') return;
    requestAnimationFrame(() => {
        let el = document.elementFromPoint(window.innerWidth / 2, 1);
        let colour = '';
        while (el && !colour) {
            const bg = getComputedStyle(el).backgroundColor;
            if (bg && bg !== 'transparent' && !/rgba\(.*,\s*0\)$/.test(bg)) colour = bg;
            el = el.parentElement;
        }
        let meta = document.querySelector<HTMLMetaElement>('meta[name="theme-color"]');
        if (!meta) {
            meta = document.createElement('meta');
            meta.name = 'theme-color';
            document.head.appendChild(meta);
        }
        meta.content = colour || getComputedStyle(document.body).backgroundColor;
    });
}

function forgetVisit() {
    try {
        sessionStorage.removeItem(KEY);
    } catch {
        /* storage blocked */
    }
}

mq?.addEventListener('change', (e) => {
    deviceDark.value = e.matches;
    apply();
    if (pref.value === 'system') listeners.forEach((fn) => fn(e.matches));
});

// The signed-in person (undefined until the first page is seen)
let userId: number | null | undefined;

/**
 * Called with every page's props. Signing in takes the account's choice, and signing out goes back to following the
 * device, without a full page load. While the same person stays signed in, the choice made on this page wins.
 */
export function syncTheme(user: { id: number } | null | undefined, saved: ThemePref | null | undefined) {
    const id = user?.id ?? null;
    if (id === userId) return;
    const firstPage = userId === undefined;
    userId = id;
    if (firstPage) return; // app.blade.php already applied it
    store.value = id ? 'account' : 'visit';
    pref.value = id ? valid(saved) : 'system';
    forgetVisit();
    apply();
}

export const themeOptions: { value: ThemePref; label: string; short: string }[] = [
    { value: 'light', label: 'Day', short: 'Day' },
    { value: 'dark', label: 'Night', short: 'Night' },
    { value: 'system', label: 'Match device', short: 'Device' },
];

export function useTheme() {
    return {
        pref,
        deviceDark,
        /** Whether a choice is saved on the account (signed in) or only for this visit. */
        saved: computed(() => store.value === 'account'),
        mode: computed(() => (pref.value === 'system' ? (deviceDark.value ? 'dark' : 'light') : pref.value)),
        set(value: ThemePref) {
            if (value === pref.value) return;
            pref.value = value;
            apply();
            if (store.value === 'account') {
                axios.put(themeRoute().url, { theme: value }).catch(() =>
                    toast('Day or night couldn’t be saved to your account.', {
                        type: 'error',
                        description: 'It’s changed on this page. Try again later to keep it on your other devices.',
                    }),
                );
                return;
            }
            try {
                if (value === 'system') sessionStorage.removeItem(KEY);
                else sessionStorage.setItem(KEY, value);
            } catch {
                /* storage blocked: keep it for this page */
            }
        },
        /** Called when the device switches while following it. */
        onDeviceChange(fn: (dark: boolean) => void) {
            listeners.add(fn);
            return () => listeners.delete(fn);
        },
    };
}
