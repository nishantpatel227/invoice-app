import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

/** Merge Tailwind classes, later ones win (shadcn-vue's cn helper). */
export function cn(...inputs: ClassValue[]): string {
    return twMerge(clsx(inputs));
}

export function initials(name = ''): string {
    return (
        name
            .trim()
            .split(/\s+/)
            .slice(0, 2)
            .map((w) => [...w][0]?.toUpperCase() ?? '')
            .join('') || '?'
    );
}

/** Chart data from its first bucket with something in it; at least three stay, so a chart never shrinks to one bar. */
export function skipEmptyStart<T>(rows: T[], value: (row: T) => number): T[] {
    const first = rows.findIndex((r) => value(r) > 0);
    return first < 1 ? rows : rows.slice(Math.max(0, Math.min(first, rows.length - 3)));
}

export function plural(count: number, word: string, many = word + 's'): string {
    return `${count} ${count === 1 ? word : many}`;
}

/** 1536 → "2 KB", 2411724 → "2.3 MB" */
export function fileSize(bytes: number): string {
    return bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}
