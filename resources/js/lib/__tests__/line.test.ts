import { describe, expect, it } from 'vitest';
import { smoothLine, started } from '../line';

const numbers = (d: string) => (d.match(/-?[\d.]+/g) ?? []).map(Number);

describe('smoothLine', () => {
    it('goes through every point and never past the highest or lowest', () => {
        const points = [
            { x: 0, y: 100 },
            { x: 10, y: 100 },
            { x: 20, y: 5 },
            { x: 30, y: 100 },
            { x: 40, y: 60 },
        ];
        const d = smoothLine(points);
        const ys = numbers(d).filter((_, i) => i % 2 === 1);
        for (const p of points) expect(d).toContain(`${p.x},${p.y}`);
        expect(Math.min(...ys)).toBeGreaterThanOrEqual(5);
        expect(Math.max(...ys)).toBeLessThanOrEqual(100);
    });

    it('is empty without points and a lone move for one', () => {
        expect(smoothLine([])).toBe('');
        expect(smoothLine([{ x: 4, y: 8 }])).toBe('M4,8');
    });
});

describe('started', () => {
    const row = (upcoming: boolean) => ({ upcoming });

    it('leaves out the weeks or months still to come', () => {
        expect(started([row(false), row(false), row(true), row(true)])).toHaveLength(2);
        expect(started([row(false), row(true), row(false), row(true)])).toHaveLength(3); // a later one with money in it
        expect(started([row(true)])).toHaveLength(0);
    });
});
