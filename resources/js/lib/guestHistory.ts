// The free invoices a visitor has made, kept only in their own browser (localStorage)
// so they can come back to them. Nothing here is sent to the server until they download
// a PDF (or, later, choose to save them to an account).
//
// Two keys: the list of invoices, and the logo, stored once for all of them.

export const GUEST_HISTORY_KEY = 'invoflow.guest-history.v1';
export const GUEST_LOGO_KEY = 'invoflow.guest-logo.v1';
/** Where the single draft was kept before there was a history; moved in on first load. */
export const OLD_GUEST_DRAFT_KEY = 'invoflow.guest-invoice.v1';
/** The most invoices kept in one browser. */
export const GUEST_HISTORY_LIMIT = 50;

export interface GuestInvoiceEntry<Form> {
    id: string;
    /** When it was last changed, as an ISO time; the list is newest first. */
    updatedAt: string;
    invoiceTax: string;
    form: Form;
}

export interface GuestHistory<Form> {
    invoices: GuestInvoiceEntry<Form>[];
    /** The invoice open in the editor, if it has been saved. */
    currentId: string | null;
}

export type SaveResult = 'saved' | 'full' | 'failed';

type HistoryStorage = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>;

function browserStorage(): HistoryStorage | null {
    try {
        return typeof window === 'undefined' ? null : window.localStorage;
    } catch {
        return null; // storage turned off (some private modes)
    }
}

function isForm(form: unknown): form is { items: unknown[] } {
    return Boolean(form) && typeof form === 'object' && Array.isArray((form as { items?: unknown }).items);
}

function readJson(storage: HistoryStorage | null, key: string): unknown {
    try {
        return JSON.parse(storage?.getItem(key) ?? 'null');
    } catch {
        return null;
    }
}

function isLogo(value: unknown): value is string {
    return typeof value === 'string' && value.startsWith('data:image/');
}

export function newEntryId(): string {
    return typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? crypto.randomUUID()
        : `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;
}

/**
 * The saved invoices, newest first. The first time, the single draft from before there
 * was a history is moved in (its logo becomes the shared logo).
 */
export function loadGuestHistory<Form extends object>(storage: HistoryStorage | null = browserStorage()): GuestHistory<Form> {
    const saved = readJson(storage, GUEST_HISTORY_KEY) as Partial<GuestHistory<Form>> | null;
    const invoices = (Array.isArray(saved?.invoices) ? saved.invoices : [])
        .filter((entry): entry is GuestInvoiceEntry<Form> => Boolean(entry) && typeof entry.id === 'string' && isForm(entry.form))
        .map((entry) => ({
            ...entry,
            updatedAt: typeof entry.updatedAt === 'string' ? entry.updatedAt : new Date(0).toISOString(),
            invoiceTax: typeof entry.invoiceTax === 'string' ? entry.invoiceTax : 'none',
        }));
    const history: GuestHistory<Form> = {
        invoices,
        currentId: typeof saved?.currentId === 'string' && invoices.some((entry) => entry.id === saved.currentId) ? saved.currentId : null,
    };

    const old = readJson(storage, OLD_GUEST_DRAFT_KEY) as { form?: unknown; invoiceTax?: unknown; logo?: unknown } | null;
    if (old && isForm(old.form)) {
        const entry: GuestInvoiceEntry<Form> = {
            id: newEntryId(),
            updatedAt: new Date().toISOString(),
            invoiceTax: typeof old.invoiceTax === 'string' ? old.invoiceTax : 'none',
            form: old.form as Form,
        };
        history.invoices.unshift(entry);
        history.currentId = entry.id;

        // Only drop the old draft once it is safely in the history.
        if (saveGuestHistory(history, storage) === 'saved') {
            if (isLogo(old.logo) && !loadGuestLogo(storage)) saveGuestLogo(old.logo, storage);
            try {
                storage?.removeItem(OLD_GUEST_DRAFT_KEY);
            } catch {
                // it will be moved again next time; the copy is harmless
            }
        }
    }

    history.invoices.sort((a, b) => b.updatedAt.localeCompare(a.updatedAt));
    return history;
}

export function saveGuestHistory<Form extends object>(history: GuestHistory<Form>, storage: HistoryStorage | null = browserStorage()): SaveResult {
    if (!storage) return 'failed';

    try {
        storage.setItem(GUEST_HISTORY_KEY, JSON.stringify(history));
        return 'saved';
    } catch (error) {
        return error instanceof DOMException && /quota/i.test(error.name) ? 'full' : 'failed';
    }
}

export function loadGuestLogo(storage: HistoryStorage | null = browserStorage()): string | null {
    try {
        const logo = storage?.getItem(GUEST_LOGO_KEY) ?? null;
        return isLogo(logo) ? logo : null;
    } catch {
        return null;
    }
}

/** Keep the logo (or remove it, with null). */
export function saveGuestLogo(logo: string | null, storage: HistoryStorage | null = browserStorage()): SaveResult {
    if (!storage) return 'failed';

    try {
        if (logo) storage.setItem(GUEST_LOGO_KEY, logo);
        else storage.removeItem(GUEST_LOGO_KEY);
        return 'saved';
    } catch (error) {
        return error instanceof DOMException && /quota/i.test(error.name) ? 'full' : 'failed';
    }
}

/** Forget every invoice and the logo, e.g. once they are saved to an account. */
export function clearGuestHistory(storage: HistoryStorage | null = browserStorage()): void {
    for (const key of [GUEST_HISTORY_KEY, GUEST_LOGO_KEY, OLD_GUEST_DRAFT_KEY]) {
        try {
            storage?.removeItem(key);
        } catch {
            // nothing to clear
        }
    }
}

/**
 * The number for the next invoice, keeping the visitor's own prefix and zero padding:
 * after "INV-009" comes "INV-010"; after "2026/7" comes "2026/8". It is one more than the
 * highest number already used with that prefix. A number with no digits gets "-2".
 */
export function nextInvoiceNumber(latest: string, used: string[] = []): string {
    const match = /^(.*?)(\d+)(\D*)$/.exec(latest.trim());
    if (!match) return latest.trim() ? `${latest.trim()}-2` : 'INV-001';

    const [, prefix, digits, suffix] = match;
    let highest = Number(digits);
    for (const number of used) {
        const other = /^(.*?)(\d+)(\D*)$/.exec(number.trim());
        if (other && other[1] === prefix && other[3] === suffix) highest = Math.max(highest, Number(other[2]));
    }

    return `${prefix}${String(highest + 1).padStart(digits.length, '0')}${suffix}`;
}

/** Read a chosen file as a data: URL, so it can be kept in the browser. */
export function fileToDataUrl(file: Blob): Promise<string> {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(String(reader.result));
        reader.onerror = () => reject(reader.error);
        reader.readAsDataURL(file);
    });
}

/** Turn a saved data: URL back into a file for the PDF upload. */
export function dataUrlToFile(dataUrl: string, name = 'logo'): File {
    const [header, base64 = ''] = dataUrl.split(',', 2);
    const type = /^data:([^;]+);base64$/.exec(header)?.[1] ?? 'application/octet-stream';
    const bytes = Uint8Array.from(atob(base64), (char) => char.charCodeAt(0));
    const extension = type === 'image/png' ? 'png' : 'jpg';

    return new File([bytes], `${name}.${extension}`, { type });
}
