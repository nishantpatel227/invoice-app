const formatters = new Map<string, Intl.NumberFormat>();

/**
 * Format an amount in a currency, e.g. formatMoney(1234.5, 'CAD') -> "$1,234.50".
 * Falls back to CAD when the currency code is missing or invalid.
 */
export function formatMoney(amount: number | string | null | undefined, currency: string | null | undefined = 'CAD'): string {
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

    return formatters.get(code)!.format(Number(amount) || 0);
}

const whole = new Intl.NumberFormat('en-CA', { style: 'currency', currency: 'CAD', maximumFractionDigits: 0 });

/** Rounded dollars for dashboards: "$18,420". */
export function formatWhole(amount: number | string | null | undefined): string {
    return whole.format(Number(amount) || 0);
}

/** Axis labels: "$2.5k". */
export function formatShort(amount: number | string | null | undefined): string {
    const n = Number(amount) || 0;
    if (n >= 1000) return '$' + (n / 1000).toFixed(n % 1000 === 0 ? 0 : 1) + 'k';
    return '$' + n;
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

const EURO = ['AT', 'BE', 'CY', 'DE', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PT', 'SI', 'SK'];
const BY_REGION: Record<string, string> = {
    CA: 'CAD',
    US: 'USD',
    GB: 'GBP',
    AU: 'AUD',
    NZ: 'NZD',
    IN: 'INR',
    SG: 'SGD',
    ZA: 'ZAR',
    CH: 'CHF',
    SE: 'SEK',
    NO: 'NOK',
    DK: 'DKK',
    PL: 'PLN',
    CZ: 'CZK',
    JP: 'JPY',
    MX: 'MXN',
    BR: 'BRL',
    AE: 'AED',
    HK: 'HKD',
    PH: 'PHP',
    ...Object.fromEntries(EURO.map((r) => [r, 'EUR'])),
};

/** A new invoice's currency from the visitor's locale ("en-CA" -> CAD, "fr-FR" -> EUR); USD when the region is unknown. */
export function currencyForLocale(locale: string | null | undefined): string {
    const region = String(locale ?? '')
        .match(/[-_]([A-Za-z]{2})\b/)?.[1]
        ?.toUpperCase();
    return (region && BY_REGION[region]) || 'USD';
}

/** Canadian sales taxes (GST, HST, PST, QST) only make sense on invoices in Canadian dollars. */
export const usesCanadianTax = (currency: string | null | undefined): boolean => String(currency ?? '').toUpperCase() === 'CAD';

/** A code Intl accepts: while someone is still typing one ("US"), CAD, as in formatMoney. */
export function currencyCode(currency: string | null | undefined): string {
    const code = String(currency ?? '').toUpperCase();
    return /^[A-Z]{3}$/.test(code) ? code : 'CAD';
}
