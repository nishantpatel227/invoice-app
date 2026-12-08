import { describe, expect, it } from 'vitest';
import { clearGuestDraft, dataUrlToFile, GUEST_DRAFT_KEY, loadGuestDraft, saveGuestDraft } from '../guestDraft';

/** A tiny in-memory localStorage; `limit` makes setItem fail above that many characters. */
function memoryStorage(limit = Infinity) {
    const data = new Map<string, string>();
    return {
        data,
        getItem: (key: string) => data.get(key) ?? null,
        setItem: (key: string, value: string) => {
            if (value.length > limit) throw new DOMException('Full', 'QuotaExceededError');
            data.set(key, value);
        },
        removeItem: (key: string) => void data.delete(key),
    };
}

const form = { from_name: 'Guest Studio', items: [{ key: 0, description: 'Work', quantity: 1, rate: 50, tax_code: null }] };
const logo = 'data:image/png;base64,' + btoa('fake-png-bytes');

describe('guest draft', () => {
    it('saves and loads a draft with its logo', () => {
        const storage = memoryStorage();

        expect(saveGuestDraft({ form, invoiceTax: 'hst13', logo }, storage)).toBe('saved');
        expect(loadGuestDraft(storage)).toEqual({ form, invoiceTax: 'hst13', logo });
    });

    it('returns null when there is nothing saved or it is not a draft', () => {
        const storage = memoryStorage();
        expect(loadGuestDraft(storage)).toBeNull();

        storage.data.set(GUEST_DRAFT_KEY, '{broken json');
        expect(loadGuestDraft(storage)).toBeNull();

        storage.data.set(GUEST_DRAFT_KEY, JSON.stringify({ form: { items: 'nope' } }));
        expect(loadGuestDraft(storage)).toBeNull();
    });

    it('ignores a saved logo that is not an image data URL', () => {
        const storage = memoryStorage();
        storage.data.set(GUEST_DRAFT_KEY, JSON.stringify({ form, invoiceTax: 'none', logo: 'https://example.com/x.png' }));

        expect(loadGuestDraft(storage)?.logo).toBeNull();
    });

    it('drops the logo when the browser is out of space', () => {
        const withoutLogo = JSON.stringify({ form, invoiceTax: 'none', logo: null }).length;
        const storage = memoryStorage(withoutLogo + 5);

        expect(saveGuestDraft({ form, invoiceTax: 'none', logo }, storage)).toBe('saved-without-logo');
        expect(loadGuestDraft(storage)?.logo).toBeNull();
    });

    it('reports failure when nothing fits or storage is unavailable', () => {
        expect(saveGuestDraft({ form, invoiceTax: 'none', logo: null }, memoryStorage(10))).toBe('failed');
        expect(saveGuestDraft({ form, invoiceTax: 'none', logo: null }, null)).toBe('failed');
    });

    it('clears the draft', () => {
        const storage = memoryStorage();
        saveGuestDraft({ form, invoiceTax: 'none', logo: null }, storage);
        clearGuestDraft(storage);

        expect(loadGuestDraft(storage)).toBeNull();
    });

    it('turns a saved logo back into a file for the upload', async () => {
        const file = dataUrlToFile(logo);

        expect(file.type).toBe('image/png');
        expect(file.name).toBe('logo.png');
        expect(await file.text()).toBe('fake-png-bytes');
    });
});
