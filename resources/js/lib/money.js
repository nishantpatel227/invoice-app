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
