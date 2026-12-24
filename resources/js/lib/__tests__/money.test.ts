import { describe, expect, it } from 'vitest';
import { currencyCode, currencyForLocale, currencySymbol, formatMoney, usesCanadianTax } from '../money';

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

describe('currencyForLocale', () => {
    it('picks the currency of the visitor’s region', () => {
        expect(currencyForLocale('en-CA')).toBe('CAD');
        expect(currencyForLocale('fr-CA')).toBe('CAD');
        expect(currencyForLocale('en-US')).toBe('USD');
        expect(currencyForLocale('en-GB')).toBe('GBP');
        expect(currencyForLocale('de-DE')).toBe('EUR');
        expect(currencyForLocale('en_AU')).toBe('AUD');
    });

    it('falls back to USD without a known region', () => {
        expect(currencyForLocale('en')).toBe('USD');
        expect(currencyForLocale('xx-ZZ')).toBe('USD');
        expect(currencyForLocale(null)).toBe('USD');
    });
});

describe('usesCanadianTax', () => {
    it('is only for Canadian dollars', () => {
        expect(usesCanadianTax('CAD')).toBe(true);
        expect(usesCanadianTax('cad')).toBe(true);
        expect(usesCanadianTax('USD')).toBe(false);
        expect(usesCanadianTax(null)).toBe(false);
    });
});

it('falls back to CAD while a currency is half typed', () => {
    expect(['', 'U', 'US', '12$', null].map(currencyCode)).toEqual(['CAD', 'CAD', 'CAD', 'CAD', 'CAD']);
    expect(currencyCode('eur')).toBe('EUR');
});
