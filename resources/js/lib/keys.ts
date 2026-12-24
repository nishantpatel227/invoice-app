const apple = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);

/** How a shortcut is written on this computer: ⌘K on a Mac, Ctrl K elsewhere */
export const keyLabel = (key: string) => (apple ? `⌘${key}` : `Ctrl ${key}`);

/** Command (Mac) or Control with this key, and nothing else held */
export const isShortcut = (e: KeyboardEvent, key: string) => (e.metaKey || e.ctrlKey) && !e.altKey && !e.shiftKey && e.key.toLowerCase() === key;
