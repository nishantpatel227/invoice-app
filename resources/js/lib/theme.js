import { ref, computed } from 'vue';

// Day / Night / Match device. The first paint is set by a script in app.blade.php.
const KEY = 'invoflow-theme';
const mq = typeof window !== 'undefined' ? window.matchMedia('(prefers-color-scheme: dark)') : null;
const pref = ref(readPref());
const deviceDark = ref(mq?.matches ?? false);
const listeners = new Set();

function readPref() {
    try {
        return localStorage.getItem(KEY) || 'system';
    } catch {
        return 'system';
    }
}

function apply() {
    const dark = pref.value === 'dark' || (pref.value === 'system' && deviceDark.value);
    document.documentElement.dataset.theme = dark ? 'dark' : 'light';
}

mq?.addEventListener('change', (e) => {
    deviceDark.value = e.matches;
    apply();
    if (pref.value === 'system') listeners.forEach((fn) => fn(e.matches));
});

export const themeOptions = [
    { value: 'light', label: 'Day', short: 'Day' },
    { value: 'dark', label: 'Night', short: 'Night' },
    { value: 'system', label: 'Match device', short: 'Device' },
];

export function useTheme() {
    return {
        pref,
        deviceDark,
        mode: computed(() => (pref.value === 'system' ? (deviceDark.value ? 'dark' : 'light') : pref.value)),
        set(value) {
            pref.value = value;
            try {
                localStorage.setItem(KEY, value);
            } catch {
                /* private mode: keep it for this visit */
            }
            apply();
        },
        /** Called when the device switches while following it. */
        onDeviceChange(fn) {
            listeners.add(fn);
            return () => listeners.delete(fn);
        },
    };
}
