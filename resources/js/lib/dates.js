// Dates arrive from Laravel as "YYYY-MM-DD". Parse them as local dates, not UTC.
export function parseDate(value) {
    if (!value) return null;
    if (value instanceof Date) return value;
    const [y, m, d] = String(value).slice(0, 10).split('-').map(Number);
    return new Date(y, m - 1, d);
}

export function toISODate(date) {
    const d = parseDate(date);
    if (!d) return '';
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

export function formatDate(value, opts = { month: 'short', day: 'numeric', year: 'numeric' }) {
    const d = parseDate(value);
    return d ? d.toLocaleDateString('en-CA', opts) : '—';
}

export function addDays(value, days) {
    const d = parseDate(value) ?? new Date();
    const out = new Date(d);
    out.setDate(out.getDate() + Number(days));
    return out;
}

export function today() {
    return toISODate(new Date());
}

/** Whole days from today to the date: negative when it has passed. */
export function daysFromToday(value) {
    const d = parseDate(value);
    if (!d) return null;
    const t = parseDate(today());
    return Math.round((d - t) / 86400000);
}

/** "just now", "5 min ago", "3 h ago", then "Dec 4" / "Dec 4, 2025", for timestamps (ISO strings). */
export function timeAgo(iso) {
    if (!iso) return '';
    const then = new Date(iso);
    const s = Math.round((Date.now() - then) / 1000);
    if (s < 45) return 'just now';
    if (s < 3600) return `${Math.round(s / 60)} min ago`;
    if (s < 86400) return `${Math.round(s / 3600)} h ago`;
    if (s < 7 * 86400) return `${Math.round(s / 86400)} d ago`;
    const sameYear = then.getFullYear() === new Date().getFullYear();
    return then.toLocaleDateString('en-CA', sameYear ? { month: 'short', day: 'numeric' } : { month: 'short', day: 'numeric', year: 'numeric' });
}

/** Full date and time for tooltips, e.g. "Dec 4, 2026, 3:12 p.m." */
export function formatDateTime(iso) {
    return iso ? new Date(iso).toLocaleString('en-CA', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
}

/** "Today", "Yesterday" or "Monday, Dec 1" for grouping a timeline by day. */
export function dayLabel(iso) {
    const d = new Date(iso);
    const t = new Date();
    const key = (x) => x.toDateString();
    if (key(d) === key(t)) return 'Today';
    t.setDate(t.getDate() - 1);
    if (key(d) === key(t)) return 'Yesterday';
    return d.toLocaleDateString('en-CA', { weekday: 'long', month: 'short', day: 'numeric', ...(d.getFullYear() !== new Date().getFullYear() && { year: 'numeric' }) });
}
