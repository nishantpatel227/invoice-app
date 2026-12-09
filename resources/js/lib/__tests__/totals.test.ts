import type { TaxCodes } from '@/types';
import { describe, expect, it } from 'vitest';
import fixture from '../../../../tests/fixtures/totals.json';
import { calculateTotals, num } from '../totals';

// The same cases run through app/Support/InvoiceTotals.php in tests/Unit/InvoiceTotalsTest.php.
describe('calculateTotals matches the server', () => {
    for (const c of fixture.cases) {
        it(c.name, () => {
            const r = calculateTotals(
                c.items,
                {
                    discount: c.discount,
                    discountType: (c as { discountType?: string }).discountType,
                    shipping: c.shipping,
                    taxPercent: c.taxPercent,
                    taxName: c.taxName,
                },
                fixture.taxCodes as unknown as TaxCodes,
            );
            expect({
                subtotal: r.subtotal,
                discount: r.discount,
                taxes: r.taxes.map((t) => ({ label: t.label, amount: t.amount })),
                taxTotal: r.taxTotal,
                shipping: r.shipping,
                total: r.total,
                lines: r.lines,
            }).toEqual(c.expected);
        });
    }
});

describe('num', () => {
    it('reads what people type', () => {
        expect(num('$1,250.50')).toBe(1250.5);
        expect(num('')).toBe(0);
        expect(num(null)).toBe(0);
        expect(num('abc')).toBe(0);
        expect(num(-3)).toBe(-3);
    });
});
