// The shape of the line charts (Components/dashboard/MoneyChart.vue, and the homepage's preview of it).

export interface Point {
    x: number;
    y: number;
}

/**
 * A curved SVG path through every point that never swings past them (monotone cubic), so a quiet month can't look
 * negative and a peak is never higher than the money behind it.
 */
export function smoothLine(points: Point[]): string {
    if (!points.length) return '';
    const n = (v: number) => Math.round(v * 100) / 100;
    const slopes = points.slice(1).map((p, i) => (p.y - points[i].y) / (p.x - points[i].x));
    const tangent = (i: number) => {
        const before = slopes[i - 1] ?? slopes[i];
        const after = slopes[i] ?? before;
        return before * after <= 0 ? 0 : (2 * before * after) / (before + after);
    };
    return points.slice(1).reduce(
        (d, p, i) => {
            const from = points[i];
            const third = (p.x - from.x) / 3;
            return `${d}C${n(from.x + third)},${n(from.y + tangent(i) * third)} ${n(p.x - third)},${n(p.y - tangent(i + 1) * third)} ${n(p.x)},${n(p.y)}`;
        },
        `M${n(points[0].x)},${n(points[0].y)}`,
    );
}

/** Without the weeks or months still to come at the end, so a line stops today instead of dropping to zero. */
export function started<T extends { upcoming: boolean }>(rows: T[]): T[] {
    return rows.slice(0, rows.findLastIndex((r) => !r.upcoming) + 1);
}
