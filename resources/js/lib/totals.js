// Same maths as app/Support/InvoiceTotals.php, for the live preview. The server's numbers are what get saved.
export const num = (v) => Number(String(v ?? '').replace(/[^0-9.-]/g, '')) || 0;
const round = (n) => Math.round((n + Number.EPSILON) * 100) / 100;
const rateLabel = (r) => `${Number(r.toFixed(3))}%`;

/** taxCodes: { code: { label, parts: [[name, rate]] } } */
export function calculateTotals(items, { discount = 0, shipping = 0, taxPercent = 0 } = {}, taxCodes = {}) {
    const pct = Math.max(0, Math.min(100, num(discount)));
    const lines = items.map((i) => round(num(i.quantity) * num(i.rate)));
    const subtotal = round(lines.reduce((s, x) => s + x, 0));
    const discountAmount = round((subtotal * pct) / 100);
    const keep = 1 - pct / 100;

    const taxes = new Map();
    if (items.some((i) => i.tax_code)) {
        items.forEach((item, n) => {
            for (const [name, rate] of taxCodes[item.tax_code || 'none']?.parts ?? []) {
                const key = `${name}|${rate}`;
                if (!taxes.has(key)) taxes.set(key, { label: `${name} ${rateLabel(rate)}`, name, rate, amount: 0 });
                taxes.get(key).amount += (lines[n] * keep * rate) / 100;
            }
        });
    } else if (num(taxPercent) > 0) {
        taxes.set('legacy', { label: `Tax ${rateLabel(num(taxPercent))}`, name: 'Tax', rate: num(taxPercent), amount: ((subtotal - discountAmount) * num(taxPercent)) / 100 });
    }

    const taxList = [...taxes.values()].map((t) => ({ ...t, amount: round(t.amount) }));
    const taxTotal = round(taxList.reduce((s, t) => s + t.amount, 0));
    const ship = round(Math.max(0, num(shipping)));
    return { subtotal, discount: discountAmount, taxes: taxList, taxTotal, shipping: ship, total: round(subtotal - discountAmount + taxTotal + ship), lines };
}
