import type { Business, Client, Invoice, LineItem, Product, TaxCodes } from '@/types';

export interface EditorDefaults {
    from_name?: string;
    currency?: string;
    terms_days?: number;
    tax_code?: string;
    tax_name?: string | null;
    tax_percent?: number | null;
    notes?: string;
    terms?: string;
}

export interface EditorUser {
    id: number;
    name: string;
    email: string;
}

/** What the invoice and estimate Create/Edit pages receive (see EditsDocuments::editorProps). */
export interface EditorProps {
    invoice?: Invoice | null;
    user?: EditorUser;
    clients: Client[];
    /** Free plan, past its limit: kept, but new invoices can't use them */
    lockedClients?: Pick<Client, 'id' | 'name' | 'company_name' | 'email'>[];
    lockedProducts?: Pick<Product, 'id' | 'name' | 'description'>[];
    /** Free plan: room to save one more */
    canAddClient?: boolean;
    usedNumbers?: string[];
    nextInvoiceNumber?: string;
    clientId?: number | null;
    products?: Product[];
    taxCodes?: TaxCodes;
    taxByProvince?: Record<string, string>;
    provinces?: Record<string, string>;
    business?: Business | null;
    defaults?: EditorDefaults;
}

/** The fields InvoicePaper draws; a saved Invoice or the editor's form both fit. */
export interface PaperInvoice {
    from_name?: string | null;
    to_name?: string | null;
    to_address?: string | null;
    invoice_number: string;
    date: string | null;
    due_date?: string | null;
    valid_until?: string | null;
    terms_label?: string | null;
    po_number?: string | null;
    payment_terms?: string | null;
    ship_to?: string | null;
    discount?: number | string | null;
    discount_type?: string | null;
    deposit?: number | string | null;
    deposit_type?: string | null;
    deposit_due?: number;
    quantity_label?: string | null;
    notes?: string | null;
    terms?: string | null;
    status: string;
    items: Pick<LineItem, 'description' | 'quantity' | 'rate' | 'tax_code'>[];
}
