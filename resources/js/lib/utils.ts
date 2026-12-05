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
            .map((w) => w[0]?.toUpperCase() ?? '')
            .join('') || '?'
    );
}

export function plural(count: number, word: string, many = word + 's'): string {
    return `${count} ${count === 1 ? word : many}`;
}
