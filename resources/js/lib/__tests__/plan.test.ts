import { describe, expect, it } from 'vitest';
import { daysLeft, openUpgrade, upgradeFor, yearlySaving } from '../plan';

describe('daysLeft', () => {
    const now = new Date('2026-12-12T12:00:00Z');

    it('rounds up part days', () => {
        expect(daysLeft('2026-12-15T12:00:00Z', now)).toBe(3);
        expect(daysLeft('2026-12-15T13:00:00Z', now)).toBe(4);
        expect(daysLeft('2026-12-12T13:00:00Z', now)).toBe(1);
    });

    it('is 0 once the date has passed or is missing', () => {
        expect(daysLeft('2026-12-12T12:00:00Z', now)).toBe(0);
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

describe('openUpgrade', () => {
    it('opens the dialog for a feature', () => {
        openUpgrade('reports');
        expect(upgradeFor.value).toBe('reports');
    });
});
