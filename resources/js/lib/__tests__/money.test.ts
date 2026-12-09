import { describe, expect, it } from 'vitest';
import { currencySymbol, formatMoney } from '../money';

describe('currencySymbol', () => {
    it('gives the narrow symbol for known currencies', () => {
        expect(currencySymbol('CAD')).toBe('$');
        expect(currencySymbol('usd')).toBe('$');
        expect(currencySymbol('EUR')).toBe('€');
        expect(currencySymbol('GBP')).toBe('£');
    });

    it('falls back to $ for missing or invalid codes', () => {
        expect(currencySymbol(null)).toBe('$');
        expect(currencySymbol('not-a-code')).toBe('$');
    });
});

describe('formatMoney', () => {
    it('formats CAD by default', () => {
        expect(formatMoney(1234.5)).toBe('$1,234.50');
    });
});
