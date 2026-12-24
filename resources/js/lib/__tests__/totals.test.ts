import type { TaxCodes } from '@/types';
import { describe, expect, it } from 'vitest';
import fixture from '../../../../tests/fixtures/totals.json';
import { calculateTotals, depositDue, num } from '../totals';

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

// The same cases as the server's in tests/Feature/PaidFeaturesTest.php
describe('depositDue', () => {
    const today = '2026-12-24';
    it.each([
        ['30%', { deposit: 30, deposit_type: 'percent', due_date: '2027-01-07' }, 300],
        ['an amount', { deposit: '250', deposit_type: 'amount', due_date: null }, 250],
        ['due today', { deposit: 50, due_date: today }, 500],
        ['past the due date: all of it is due', { deposit: 50, due_date: '2026-12-23' }, 0],
        ['100% is just the total', { deposit: 100 }, 0],
        ['more than the total', { deposit: 5000, deposit_type: 'amount' }, 0],
        ['none', { deposit: 0 }, 0],
    ])('%s', (_, invoice, expected) => expect(depositDue(invoice, 1000, today)).toBe(expected));
});
