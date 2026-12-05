import { clsx } from 'clsx';
import { twMerge } from 'tailwind-merge';

/** Merge Tailwind classes, later ones win (shadcn-vue's cn helper). */
export function cn(...inputs) {
    return twMerge(clsx(inputs));
}

export function initials(name = '') {
    return name.trim().split(/\s+/).slice(0, 2).map((w) => w[0]?.toUpperCase() ?? '').join('') || '?';
}

export function plural(count, word, many = word + 's') {
    return `${count} ${count === 1 ? word : many}`;
}
