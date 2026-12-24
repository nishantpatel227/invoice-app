import { describe, expect, it } from 'vitest';
import { skipEmptyStart } from '../utils';

describe('skipEmptyStart', () => {
    const cut = (rows: number[]) => skipEmptyStart(rows, (n) => n);

    it('starts at the first month with money', () => expect(cut([0, 0, 5, 0, 3, 1])).toEqual([5, 0, 3, 1]));
    it('keeps three buckets, and everything when there is no money', () => {
        expect(cut([0, 0, 0, 0, 7])).toEqual([0, 0, 7]);
        expect(cut([0, 0, 0, 0])).toEqual([0, 0, 0, 0]);
        expect(cut([4, 0])).toEqual([4, 0]);
    });
});
