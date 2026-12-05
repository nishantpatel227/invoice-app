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
