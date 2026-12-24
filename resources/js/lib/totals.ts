import type { LineItem, TaxCodes, TaxLine, Totals } from '@/types';

// Same maths as app/Support/InvoiceTotals.php, for the live preview. The server's numbers are what get saved.
// Lines with the "custom" code use the invoice's own rate and name (taxPercent, taxName).
export const num = (v: unknown): number => Number(String(v ?? '').replace(/[^0-9.-]/g, '')) || 0;
const round = (n: number) => Math.round((n + Number.EPSILON) * 100) / 100;
const rateLabel = (r: number) => `${Number(r.toFixed(3))}%`;

interface Adjustments {
    discount?: number | string;
    /** 'percent' (default) or 'amount': a fixed amount off, spread over the lines in proportion. */
    discountType?: string | null;
    shipping?: number | string;
    taxPercent?: number | string;
    /** Name for the custom rate, e.g. VAT. Defaults to Tax. */
    taxName?: string | null;
}

/** taxCodes: { code: { label, parts: [[name, rate]] } } */
export function calculateTotals(
    items: Pick<LineItem, 'quantity' | 'rate' | 'tax_code'>[],
    { discount = 0, discountType = 'percent', shipping = 0, taxPercent = 0, taxName = null }: Adjustments = {},
    taxCodes: TaxCodes = {},
): Totals & { lines: number[] } {
    const lines = items.map((i) => round(num(i.quantity) * num(i.rate)));
    const subtotal = round(lines.reduce((s, x) => s + x, 0));
    let discountAmount: number;
    let keep: number;
    if (discountType === 'amount') {
        discountAmount = round(Math.min(Math.max(0, num(discount)), Math.max(0, subtotal)));
        keep = subtotal > 0 ? 1 - discountAmount / subtotal : 1;
    } else {
        const pct = Math.max(0, Math.min(100, num(discount)));
        discountAmount = round((subtotal * pct) / 100);
        keep = 1 - pct / 100;
    }

    const rateIn = Math.max(0, num(taxPercent));
    const nameIn = (taxName ?? '').trim() || 'Tax';
    const taxes = new Map<string, TaxLine & { name: string; rate: number }>();
    if (items.some((i) => i.tax_code)) {
        items.forEach((item, n) => {
            const parts: [string, number][] =
                item.tax_code === 'custom' ? (rateIn > 0 ? [[nameIn, rateIn]] : []) : (taxCodes[item.tax_code || 'none']?.parts ?? []);
            for (const [name, rate] of parts) {
                const key = `${name}|${rate}`;
                if (!taxes.has(key)) taxes.set(key, { label: `${name} ${rateLabel(rate)}`, name, rate, amount: 0 });
                taxes.get(key)!.amount += (lines[n] * keep * rate) / 100;
            }
        });
    } else if (rateIn > 0) {
        taxes.set('legacy', {
            label: `${nameIn} ${rateLabel(rateIn)}`,
            name: nameIn,
            rate: rateIn,
            amount: ((subtotal - discountAmount) * rateIn) / 100,
        });
    }

    const taxList = [...taxes.values()].map((t) => ({ ...t, amount: round(t.amount) }));
    const taxTotal = round(taxList.reduce((s, t) => s + t.amount, 0));
    const ship = round(Math.max(0, num(shipping)));
    return {
        subtotal,
        discount: discountAmount,
        taxes: taxList,
        taxTotal,
        shipping: ship,
        total: round(subtotal - discountAmount + taxTotal + ship),
        lines,
    };
}

/**
 * What's left of the deposit, for the preview while typing. Same rule as Invoice::depositDue on the server: 0 when it
 * would be everything owed anyway, or once the due date has passed. The total is without a late fee.
 */
export function depositDue(
    { deposit, deposit_type, due_date }: { deposit?: number | string | null; deposit_type?: string | null; due_date?: string | null },
    total: number,
    today: string,
): number {
    const asked = Math.max(0, num(deposit));
    if (!asked || (due_date && due_date < today)) return 0;
    const due = round(deposit_type === 'amount' ? asked : (total * Math.min(100, asked)) / 100);
    return due < total ? due : 0;
}
