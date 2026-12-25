const formatters = new Map<string, Intl.NumberFormat>();

/**
 * Format an amount in a currency, e.g. formatMoney(1234.5, 'CAD') -> "$1,234.50".
 * Falls back to CAD when the currency code is missing or invalid. App\Support\Money::format writes emails and PDFs
 * the same way; both are tested against tests/fixtures/money.json (#133).
 */
export function formatMoney(amount: number | string | null | undefined, currency: string | null | undefined = 'CAD'): string {
    const code = currencyCode(currency);
    if (!formatters.has(code)) {
        // signDisplay 'negative': no "-$0.00" for an amount that rounds to nothing
        formatters.set(code, new Intl.NumberFormat('en-CA', { style: 'currency', currency: code, signDisplay: 'negative' }));
    }

    return formatters.get(code)!.format(Number(amount) || 0);
}

/** Rounded amounts for dashboards: "$18,420". */
export function formatWhole(amount: number | string | null | undefined, currency: string | null | undefined = 'CAD'): string {
    return new Intl.NumberFormat('en-CA', { style: 'currency', currency: currencyCode(currency), maximumFractionDigits: 0 }).format(
        Number(amount) || 0,
    );
}

/** Axis labels: "$2.5k". */
export function formatShort(amount: number | string | null | undefined, currency: string | null | undefined = 'CAD'): string {
    const n = Number(amount) || 0;
    const symbol = currencySymbol(currency);
    if (n >= 1000) return symbol + (n / 1000).toFixed(n % 1000 === 0 ? 0 : 1) + 'k';
    return symbol + Math.round(n); // "$533", never "$532.5" (#146)
}

/** The symbol for a currency code, e.g. "$" for CAD, "€" for EUR. Falls back to "$". */
export function currencySymbol(currency: string | null | undefined): string {
    try {
        const parts = new Intl.NumberFormat('en-CA', {
            style: 'currency',
            currency: String(currency || 'CAD').toUpperCase(),
            currencyDisplay: 'narrowSymbol',
        }).formatToParts(0);
        return parts.find((p) => p.type === 'currency')?.value ?? '$';
    } catch {
        return '$';
    }
}

/** The currencies an invoice can be made in, Canadian dollars first. */
export const currencies = [
    'CAD',
    'USD',
    'EUR',
    'GBP',
    'AUD',
    'NZD',
    'INR',
    'SGD',
    'ZAR',
    'CHF',
    'SEK',
    'NOK',
    'DKK',
    'PLN',
    'CZK',
    'JPY',
    'MXN',
    'BRL',
    'AED',
    'HKD',
    'PHP',
];

/** Canadian sales taxes (GST, HST, PST, QST) only make sense on invoices in Canadian dollars. */
export const usesCanadianTax = (currency: string | null | undefined): boolean => String(currency ?? '').toUpperCase() === 'CAD';

/** A code Intl accepts: while someone is still typing one ("US"), CAD, as in formatMoney. */
export function currencyCode(currency: string | null | undefined): string {
    const code = String(currency ?? '').toUpperCase();
    return /^[A-Z]{3}$/.test(code) ? code : 'CAD';
}
