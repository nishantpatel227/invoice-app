import { describe, expect, it } from 'vitest';
import {
    clearGuestHistory,
    dataUrlToFile,
    GUEST_HISTORY_KEY,
    GUEST_LOGO_KEY,
    type GuestHistory,
    loadGuestHistory,
    loadGuestLogo,
    nextInvoiceNumber,
    OLD_GUEST_DRAFT_KEY,
    saveGuestHistory,
    saveGuestLogo,
} from '../guestHistory';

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

type Form = { invoice_number: string; items: { description: string }[] };
const form = (invoice_number: string): Form => ({ invoice_number, items: [{ description: 'Work' }] });
const logo = 'data:image/png;base64,' + btoa('fake-png-bytes');
const entry = (id: string, updatedAt: string) => ({ id, updatedAt, invoiceTax: 'hst13', form: form(id) });

describe('guest history', () => {
    it('saves and loads invoices newest first, with the open one', () => {
        const storage = memoryStorage();
        const history: GuestHistory<Form> = {
            invoices: [entry('INV-001', '2026-12-01T10:00:00Z'), entry('INV-002', '2026-12-02T10:00:00Z')],
            currentId: 'INV-001',
        };

        expect(saveGuestHistory(history, storage)).toBe('saved');
        const loaded = loadGuestHistory<Form>(storage);
        expect(loaded.invoices.map((e) => e.id)).toEqual(['INV-002', 'INV-001']);
        expect(loaded.currentId).toBe('INV-001');
    });

    it('starts empty when nothing is saved or what is saved is broken', () => {
        const storage = memoryStorage();
        expect(loadGuestHistory(storage)).toEqual({ invoices: [], currentId: null });

        storage.data.set(GUEST_HISTORY_KEY, '{broken json');
        expect(loadGuestHistory(storage)).toEqual({ invoices: [], currentId: null });

        storage.data.set(GUEST_HISTORY_KEY, JSON.stringify({ invoices: [{ id: 'x', form: { items: 'nope' } }, null], currentId: 'x' }));
        expect(loadGuestHistory(storage)).toEqual({ invoices: [], currentId: null });
    });

    it('moves the single draft from before there was a history in, with its logo', () => {
        const storage = memoryStorage();
        storage.data.set(OLD_GUEST_DRAFT_KEY, JSON.stringify({ form: form('INV-007'), invoiceTax: 'gst', logo }));

        const history = loadGuestHistory<Form>(storage);
        expect(history.invoices).toHaveLength(1);
        expect(history.invoices[0]).toMatchObject({ invoiceTax: 'gst', form: form('INV-007') });
        expect(history.currentId).toBe(history.invoices[0].id);
        expect(loadGuestLogo(storage)).toBe(logo);
        expect(storage.data.has(OLD_GUEST_DRAFT_KEY)).toBe(false);

        // Loading again doesn't add it twice.
        expect(loadGuestHistory<Form>(storage).invoices).toHaveLength(1);
    });

    it('keeps the old draft if the history could not be saved', () => {
        const storage = memoryStorage(10);
        storage.data.set(OLD_GUEST_DRAFT_KEY, JSON.stringify({ form: form('INV-007'), invoiceTax: 'gst', logo: null }));

        expect(loadGuestHistory<Form>(storage).invoices).toHaveLength(1); // still shown this time
        expect(storage.data.has(OLD_GUEST_DRAFT_KEY)).toBe(true);
    });

    it('says when the browser is full', () => {
        expect(saveGuestHistory({ invoices: [entry('INV-001', '2026-12-01T10:00:00Z')], currentId: null }, memoryStorage(10))).toBe('full');
        expect(saveGuestHistory({ invoices: [], currentId: null }, null)).toBe('failed');
        expect(saveGuestLogo(logo, memoryStorage(10))).toBe('full');
    });

    it('stores the logo once and removes it', () => {
        const storage = memoryStorage();
        expect(saveGuestLogo(logo, storage)).toBe('saved');
        expect(loadGuestLogo(storage)).toBe(logo);

        storage.data.set(GUEST_LOGO_KEY, 'javascript:alert(1)');
        expect(loadGuestLogo(storage)).toBeNull();

        saveGuestLogo(null, storage);
        expect(storage.data.has(GUEST_LOGO_KEY)).toBe(false);
    });

    it('clears every invoice and the logo', () => {
        const storage = memoryStorage();
        saveGuestHistory({ invoices: [entry('INV-001', '2026-12-01T10:00:00Z')], currentId: null }, storage);
        saveGuestLogo(logo, storage);

        clearGuestHistory(storage);
        expect(storage.data.size).toBe(0);
    });
});

describe('nextInvoiceNumber', () => {
    it('counts up, keeping the prefix and the zero padding', () => {
        expect(nextInvoiceNumber('INV-001')).toBe('INV-002');
        expect(nextInvoiceNumber('INV-009')).toBe('INV-010');
        expect(nextInvoiceNumber('INV-999')).toBe('INV-1000');
        expect(nextInvoiceNumber('2026/7')).toBe('2026/8');
        expect(nextInvoiceNumber('ACME-2026-0041')).toBe('ACME-2026-0042');
        expect(nextInvoiceNumber('12A')).toBe('13A');
    });

    it('goes past the highest number already used with that prefix', () => {
        expect(nextInvoiceNumber('INV-002', ['INV-001', 'INV-005', 'INV-002', 'Q-100'])).toBe('INV-006');
    });

    it('handles numbers without digits', () => {
        expect(nextInvoiceNumber('Website')).toBe('Website-2');
        expect(nextInvoiceNumber('  ')).toBe('INV-001');
    });
});

describe('dataUrlToFile', () => {
    it('turns a saved logo back into a file', async () => {
        const file = dataUrlToFile(logo);
        expect(file.name).toBe('logo.png');
        expect(file.type).toBe('image/png');
        expect(await file.text()).toBe('fake-png-bytes');
    });
});
