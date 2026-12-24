// Dates arrive from Laravel as "YYYY-MM-DD". Parse them as local dates, not UTC.
export type DateInput = string | Date | null | undefined;

export function parseDate(value: DateInput): Date | null {
    if (!value) return null;
    if (value instanceof Date) return value;
    const [y, m, d] = String(value).slice(0, 10).split('-').map(Number);
    return new Date(y, m - 1, d);
}

export function toISODate(date: DateInput): string {
    const d = parseDate(date);
    if (!d) return '';
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

export function formatDate(value: DateInput, opts: Intl.DateTimeFormatOptions = { month: 'short', day: 'numeric', year: 'numeric' }): string {
    const d = parseDate(value);
    return d ? d.toLocaleDateString('en-CA', opts) : '—';
}

export function addDays(value: DateInput, days: number | string): Date {
    const d = parseDate(value) ?? (parseDate(today()) as Date);
    const out = new Date(d);
    out.setDate(out.getDate() + Number(days));
    return out;
}

let zone: string | undefined;
/** The business's time zone (shared by the server on signed-in and client pages); none means this device's. */
export function setTimeZone(value: unknown) {
    zone = typeof value === 'string' && value ? value : undefined;
}

export function today(): string {
    if (!zone) return toISODate(new Date());
    try {
        // en-CA writes dates as YYYY-MM-DD
        return new Intl.DateTimeFormat('en-CA', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
    } catch {
        return toISODate(new Date()); // a zone this browser doesn't know
    }
}

/** Whole days from today to the date: negative when it has passed. */
export function daysFromToday(value: DateInput): number | null {
    const d = parseDate(value);
    if (!d) return null;
    const t = parseDate(today()) as Date;
    return Math.round((d.getTime() - t.getTime()) / 86400000);
}

/** "just now", "5 min ago", "3 h ago", then "Dec 4" / "Dec 4, 2025", for timestamps (ISO strings). */
export function timeAgo(iso: string | null | undefined): string {
    if (!iso) return '';
    const then = new Date(iso);
    const s = Math.round((Date.now() - then.getTime()) / 1000);
    if (s < 45) return 'just now';
    if (s < 3600) return `${Math.round(s / 60)} min ago`;
    if (s < 86400) return `${Math.round(s / 3600)} h ago`;
    if (s < 7 * 86400) return `${Math.round(s / 86400)} d ago`;
    const sameYear = then.getFullYear() === new Date().getFullYear();
    return then.toLocaleDateString('en-CA', sameYear ? { month: 'short', day: 'numeric' } : { month: 'short', day: 'numeric', year: 'numeric' });
}

/** Full date and time for tooltips, e.g. "Dec 4, 2026, 3:12 p.m." */
export function formatDateTime(iso: string | null | undefined): string {
    return iso ? new Date(iso).toLocaleString('en-CA', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
}

/** "Today", "Yesterday" or "Monday, Dec 1" for grouping a timeline by day. */
export function dayLabel(iso: string): string {
    const d = new Date(iso);
    const t = new Date();
    const key = (x: Date) => x.toDateString();
    if (key(d) === key(t)) return 'Today';
    t.setDate(t.getDate() - 1);
    if (key(d) === key(t)) return 'Yesterday';
    return d.toLocaleDateString('en-CA', {
        weekday: 'long',
        month: 'short',
        day: 'numeric',
        ...(d.getFullYear() !== new Date().getFullYear() && { year: 'numeric' }),
    });
}
