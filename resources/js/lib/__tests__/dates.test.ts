import { afterEach, describe, expect, it, vi } from 'vitest';
import { daysFromToday, setTimeZone, today } from '../dates';

describe('today in the business’s time zone', () => {
    afterEach(() => {
        setTimeZone(null);
        vi.useRealTimers();
    });

    it('is still the 24th in Alberta when it is the 25th in UTC', () => {
        vi.useFakeTimers({ now: new Date('2026-12-25T03:00:00Z') });
        setTimeZone('America/Edmonton');
        expect(today()).toBe('2026-12-24');
        expect(daysFromToday('2026-12-24')).toBe(0);
        setTimeZone('Asia/Tokyo');
        expect(today()).toBe('2026-12-25');
    });

    it('falls back to the device for a zone it does not know', () => {
        setTimeZone('Mars/Base');
        expect(today()).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    });
});
