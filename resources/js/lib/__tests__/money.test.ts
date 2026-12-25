import { describe, expect, it } from 'vitest';
import { currencyCode, currencySymbol, formatMoney, formatShort, usesCanadianTax } from '../money';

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

// One money format (#133): App\Support\Money::format is tested against the same cases (tests/Unit/MoneyFormatTest.php)
import moneyFixture from '../../../../tests/fixtures/money.json';

describe('formatMoney matches emails and PDFs', () => {
    it.each(moneyFixture.cases)('$amount $currency → $text', ({ amount, currency, text }) => {
        expect(formatMoney(amount, currency)).toBe(text);
    });
});

describe('formatShort', () => {
    it('never shows one decimal on a short amount (#146)', () => {
        expect(formatShort(532.5)).toBe('$533');
        expect(formatShort(2500)).toBe('$2.5k');
        expect(formatShort(3000)).toBe('$3k');
    });
});
