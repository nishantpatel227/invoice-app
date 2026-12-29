// Shapes of what the dashboard controller sends.

export interface ChartBucket {
    label: string;
    collected: number;
    outstanding: number;
    issued: number;
    from: string;
    to: string;
    /** Still to come, with nothing in it yet */
    upcoming: boolean;
}

export interface Kpi {
    value: number;
    previous?: number;
}

export interface AttentionRow {
    id: number;
    number: string;
    client: string;
    total: number;
    currency: string;
    tone: 'overdue' | 'sent' | 'draft';
    label: string;
    action: 'remind' | 'view' | 'send';
}

export interface TopClient {
    /** null: everyone else, together */
    id: number | null;
    name: string;
    total: number;
}
