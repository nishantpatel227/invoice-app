// Shapes of what Laravel sends to the pages. Money is a number (dollars), dates are "YYYY-MM-DD" strings.

export type Role = 'owner' | 'accountant' | 'viewer';
export type InvoiceStatus = 'draft' | 'sent' | 'paid';
export type EstimateStatus = 'draft' | 'sent' | 'accepted' | 'declined';
export type DisplayStatus = 'draft' | 'sent' | 'viewed' | 'partial' | 'paid' | 'overdue' | 'accepted' | 'declined' | 'expired' | 'converted';

/** Paid-plan features (App\\Enums\\Feature). Everything else is free. */
export type Feature =
    | 'clients'
    | 'products'
    | 'estimates'
    | 'emailing'
    | 'portal'
    | 'online_payments'
    | 'recurring'
    | 'reminders'
    | 'deposits'
    | 'late_fees'
    | 'attachments'
    | 'statements'
    | 'reports'
    | 'expenses'
    | 'teams';

/** The open team's plan: "paid" while subscribed or on the 30-day trial. */
export interface Plan {
    name: 'free' | 'paid';
    subscribed: boolean;
    onTrial: boolean;
    trialEndsAt: string | null;
    /** Never had a trial: the owner can start one, no card (once per account). */
    canStartTrial: boolean;
    trialDays: number;
    /** Set once the trial has ended and the team is on the free plan. */
    trialEndedAt: string | null;
    /** A subscription payment failed and Stripe is retrying: still paid, the card needs updating. */
    pastDue: boolean;
    /** Cancelled: paid until this date. */
    endsAt: string | null;
    /** Pro from InvoLeaf with nothing to pay, until this date. */
    freeUntil: string | null;
    seats: number;
    /** How many can be saved on this plan; null = no limit. */
    limits: { clients: number | null; products: number | null };
    features: Record<Feature, boolean>;
}

export interface SharedProps {
    auth: {
        user: { id: number; name: string; email: string; email_verified_at: string | null } | null;
        // Day / Night / Match device saved on the account; null when signed out
        theme: 'light' | 'dark' | 'system' | null;
        team: { id: number; name: string; personal_team: boolean; role: Role } | null;
        teams: { id: number; name: string; role: Role }[];
        can: { edit: boolean; manageTeam: boolean };
        plan: Plan | null;
    };
    /** What Pro adds and costs, for the upgrade dialog (signed in only). */
    paidPlan: {
        prices: { monthly: number; yearly: number };
        currency: string;
        seats: number;
        features: Record<Feature, { label: string; description: string }>;
    } | null;
    appVersion: string;
    idleMinutes: number | null;
    overdueCount: number;
    errors: Record<string, string>;
    [key: string]: unknown;
}

export interface Client {
    id: number;
    name: string;
    type?: 'individual' | 'business';
    company_name?: string | null;
    contact_person?: string | null;
    email?: string | null;
    currency?: string | null;
    billing_address_line1?: string | null;
    billing_address_line2?: string | null;
    billing_city?: string | null;
    billing_state?: string | null;
    billing_postal_code?: string | null;
    billing_country?: string | null;
    [key: string]: unknown;
}

export interface LineItem {
    id?: number | null;
    description: string;
    quantity: number | string;
    rate: number | string;
    amount?: number;
    tax_code?: string | null;
    product_id?: number | null;
    /** The expense this line bills */
    expense_id?: number | null;
}

export interface TaxLine {
    label: string;
    name?: string;
    rate?: number;
    amount: number;
}

export interface TaxCode {
    label: string;
    parts: [string, number][];
}
export type TaxCodes = Record<string, TaxCode>;

export interface Invoice {
    id: number;
    invoice_number: string;
    client_id: number | null;
    client?: Client | null;
    to_name?: string | null;
    to_email?: string | null;
    to_address?: string | null;
    from_name?: string | null;
    date: string | null;
    due_date: string | null;
    valid_until?: string | null;
    payment_terms?: string | null;
    po_number?: string | null;
    ship_to?: string | null;
    status: InvoiceStatus | EstimateStatus;
    display_status: DisplayStatus;
    subtotal: number;
    discount: number;
    discount_type?: 'percent' | 'amount' | null;
    /** The discount in money, worked out on the server */
    discount_amount?: number;
    shipping: number;
    tax_percent: number;
    tax_name?: string | null;
    tax_total: number;
    tax_breakdown: TaxLine[] | null;
    total: number;
    amount_paid: number;
    balance: number;
    deposit?: number;
    deposit_type?: 'percent' | 'amount' | null;
    /** What's left of the deposit, worked out on the server */
    deposit_due?: number;
    /** Included in the total */
    late_fee?: number;
    currency: string;
    quantity_label?: string | null;
    notes?: string | null;
    terms?: string | null;
    sent_at?: string | null;
    viewed_at?: string | null;
    paid_at?: string | null;
    items: LineItem[];
    estimate?: { id: number; invoice_number: string } | null;
    converted_invoice?: { id: number; invoice_number: string } | null;
}

/** A file that goes out with an invoice. Clients don't get the id. */
export interface InvoiceFile {
    id?: number;
    name: string;
    size: number;
    url: string;
}

export interface Payment {
    id: number;
    amount: number;
    paid_at: string;
    method: string;
    reference?: string | null;
    notes?: string | null;
}

export interface Product {
    id: number;
    name: string;
    description: string | null;
    unit_price: number;
    unit: string | null;
    tax_code: string | null;
    is_active?: boolean;
}

/** A row on the Expenses page (ExpenseController::row). */
export interface Expense {
    frequency: string | null;
    next_run_on: string | null;
    generated: boolean;
    id: number;
    date: string;
    vendor: string;
    category: string;
    description: string | null;
    amount: number;
    tax_amount: number;
    total: number;
    currency: string;
    billable: boolean;
    client: { id: number; name: string } | null;
    invoice: { id: number; invoice_number: string; status: string } | null;
    receipt: { name: string | null; url: string } | null;
}

export interface Business {
    /** Client pages only: a business on the free plan */
    shows_involeaf?: boolean;
    name: string;
    email?: string | null;
    phone?: string | null;
    website?: string | null;
    address: string[];
    tax_number?: string | null;
    /** What the tax number is called on the invoice: "GST/HST" (default) or "Tax no." */
    tax_label?: string | null;
    logo_url?: string | null;
}

export interface EmailDefaults {
    to: string | null;
    subject: string;
    message: string;
    reminder_subject: string;
    reminder_message: string;
}

export interface RecurringSchedule {
    id: number;
    name: string | null;
    frequency: string;
    next_run_on: string;
    ends_on: string | null;
    auto_send: boolean;
    is_active: boolean;
}

export interface Totals {
    subtotal: number;
    discount: number;
    taxes: TaxLine[];
    taxTotal: number;
    shipping: number;
    /** Included in the total */
    lateFee?: number;
    total: number;
    lines?: number[];
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
    prev_page_url: string | null;
    next_page_url: string | null;
}

export interface HistoryEntry {
    id: number;
    who: string;
    is_you: boolean;
    external: 'client' | 'automatic' | null;
    text: string;
    kind: string;
    type: string;
    changes: { label: string; kind: 'money' | 'date' | 'text'; from: unknown; to: unknown; currency?: string | null }[];
    link: string | null;
    at: string;
}
