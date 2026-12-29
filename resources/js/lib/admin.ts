export type Level = 'pro' | 'gift' | 'trial' | 'free';

/** Membership levels as a label and badge class. */
export const levels: Record<Level, { label: string; badge: string }> = {
    pro: { label: 'Pro', badge: 'b-paid' },
    gift: { label: 'Pro for free', badge: 'b-paid' },
    trial: { label: 'Trial', badge: 'b-sent' },
    free: { label: 'Free', badge: 'b-draft' },
};

export interface ActionField {
    name: 'name' | 'email' | 'role' | 'until' | 'typed';
    label: string;
    type: 'text' | 'email' | 'date' | 'role';
    value?: string;
    hint?: string;
    optional?: boolean;
}
/** One thing the admin can do, as shown in AdminActionDialog. */
export interface AdminActionSpec {
    title: string;
    description?: string;
    confirm: string;
    danger?: boolean;
    method: 'post' | 'put' | 'delete';
    url: string;
    fields?: ActionField[];
    /** Asks why, for the record. Off for harmless emails. */
    reason?: boolean;
}

export interface AdminChange {
    id: number;
    at: string;
    by: string;
    userId: number;
    email: string | null;
    summary: string;
    detail: string | null;
    reason: string | null;
    exists?: boolean;
}
