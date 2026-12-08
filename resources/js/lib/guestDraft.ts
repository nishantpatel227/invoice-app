// The free invoice a visitor is working on, kept only in their own browser (localStorage)
// so it survives closing the tab. Nothing here is ever sent to the server until they
// download the PDF.

export const GUEST_DRAFT_KEY = 'invoflow.guest-invoice.v1';

export interface GuestDraft<Form> {
    form: Form;
    invoiceTax: string;
    /** The logo as a data: URL, or null. */
    logo: string | null;
}

type DraftStorage = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>;

function browserStorage(): DraftStorage | null {
    try {
        return typeof window === 'undefined' ? null : window.localStorage;
    } catch {
        return null; // storage turned off (some private modes)
    }
}

/** The saved draft, or null when there is none or it can't be read. */
export function loadGuestDraft<Form extends object>(storage: DraftStorage | null = browserStorage()): GuestDraft<Form> | null {
    try {
        const draft = JSON.parse(storage?.getItem(GUEST_DRAFT_KEY) ?? 'null');

        if (!draft || typeof draft !== 'object' || !draft.form || typeof draft.form !== 'object' || !Array.isArray(draft.form.items)) {
            return null;
        }

        return {
            form: draft.form as Form,
            invoiceTax: typeof draft.invoiceTax === 'string' ? draft.invoiceTax : 'none',
            logo: typeof draft.logo === 'string' && draft.logo.startsWith('data:image/') ? draft.logo : null,
        };
    } catch {
        return null;
    }
}

/**
 * Save the draft. If the browser is out of space, try again without the logo.
 * Returns 'saved', 'saved-without-logo' or 'failed'.
 */
export function saveGuestDraft<Form extends object>(
    draft: GuestDraft<Form>,
    storage: DraftStorage | null = browserStorage(),
): 'saved' | 'saved-without-logo' | 'failed' {
    if (!storage) return 'failed';

    try {
        storage.setItem(GUEST_DRAFT_KEY, JSON.stringify(draft));
        return 'saved';
    } catch {
        if (!draft.logo) return 'failed';
    }

    try {
        storage.setItem(GUEST_DRAFT_KEY, JSON.stringify({ ...draft, logo: null }));
        return 'saved-without-logo';
    } catch {
        return 'failed';
    }
}

export function clearGuestDraft(storage: DraftStorage | null = browserStorage()): void {
    try {
        storage?.removeItem(GUEST_DRAFT_KEY);
    } catch {
        // nothing to clear
    }
}

/** Read a chosen file as a data: URL, so it can be kept with the draft. */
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
