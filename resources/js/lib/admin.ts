export type Level = 'pro' | 'trial' | 'free';

/** Membership levels as a label and badge class. */
export const levels: Record<Level, { label: string; badge: string }> = {
    pro: { label: 'Pro', badge: 'b-paid' },
    trial: { label: 'Trial', badge: 'b-sent' },
    free: { label: 'Free', badge: 'b-draft' },
};
