import { describe, expect, it } from 'vitest';
import { daysLeft, openUpgrade, planPrice, upgradeFor, yearlySaving } from '../plan';

describe('daysLeft', () => {
    // Local times, so the calendar-day count doesn't depend on the machine's time zone
    const now = new Date(2026, 11, 13, 12, 14); // Dec 13, 12:14

    it('counts calendar days to the end date, whatever the time of day', () => {
        expect(daysLeft(new Date(2027, 0, 11, 12, 38).toISOString(), now)).toBe(29); // ends Jan 11 → 29 days
        expect(daysLeft(new Date(2027, 0, 11, 9, 0).toISOString(), now)).toBe(29);
        expect(daysLeft(new Date(2026, 11, 16, 0, 5).toISOString(), now)).toBe(3);
        expect(daysLeft(new Date(2026, 11, 14, 23, 59).toISOString(), now)).toBe(1);
    });

    it('is 30 on the day a 30-day trial starts', () => {
        const start = new Date(2026, 11, 13, 0, 46);
        const end = new Date(start);
        end.setDate(end.getDate() + 30);
        expect(daysLeft(end.toISOString(), start)).toBe(30);
    });

    it('is 0 on the last day, once the date has passed, or when missing', () => {
        expect(daysLeft(new Date(2026, 11, 13, 23, 0).toISOString(), now)).toBe(0);
        expect(daysLeft(new Date(2026, 11, 13, 9, 0).toISOString(), now)).toBe(0);
        expect(daysLeft('2026-12-01T00:00:00Z', now)).toBe(0);
        expect(daysLeft(null, now)).toBe(0);
    });
});

describe('yearlySaving', () => {
    it('compares a year against twelve months', () => {
        expect(yearlySaving(5.99, 59)).toBe(18);
        expect(yearlySaving(10, 120)).toBe(0);
        expect(yearlySaving(0, 0)).toBe(0);
    });
});

describe('planPrice', () => {
    it('says which dollars, unlike an invoice amount', () => {
        expect(planPrice(5.99, 'CAD')).toBe('CA$5.99');
        expect(planPrice(59, 'CAD')).toBe('CA$59.00');
        expect(planPrice(5.99, 'USD')).toBe('US$5.99');
    });
});

describe('openUpgrade', () => {
    it('opens the dialog for a feature', () => {
        openUpgrade('reports');
        expect(upgradeFor.value).toBe('reports');
    });
});
