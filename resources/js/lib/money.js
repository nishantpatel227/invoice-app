const formatters = new Map();

/**
 * Format an amount in a currency, e.g. formatMoney(1234.5, 'CAD') -> "$1,234.50".
 * Falls back to CAD when the currency code is missing or invalid.
 */
export function formatMoney(amount, currency = 'CAD') {
    let code = String(currency || 'CAD').toUpperCase();

    if (!formatters.has(code)) {
        try {
            formatters.set(code, new Intl.NumberFormat('en-CA', { style: 'currency', currency: code }));
        } catch {
            code = 'CAD';
            if (!formatters.has(code)) {
                formatters.set(code, new Intl.NumberFormat('en-CA', { style: 'currency', currency: code }));
            }
        }
    }

    return formatters.get(code).format(Number(amount) || 0);
}

const whole = new Intl.NumberFormat('en-CA', { style: 'currency', currency: 'CAD', maximumFractionDigits: 0 });

/** Rounded dollars for dashboards: "$18,420". */
export function formatWhole(amount) {
    return whole.format(Number(amount) || 0);
}

/** Axis labels: "$2.5k". */
export function formatShort(amount) {
    const n = Number(amount) || 0;
    if (n >= 1000) return '$' + (n / 1000).toFixed(n % 1000 === 0 ? 0 : 1) + 'k';
    return '$' + n;
}
