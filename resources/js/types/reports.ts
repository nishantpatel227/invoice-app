// Shapes of what ReportsController sends.

export interface ReportSummary {
    invoiced: number;
    invoiced_count: number;
    collected: number;
    payments_count: number;
    tax: number;
    outstanding: number;
}

export interface TaxRow {
    name: string;
    rate: number;
    taxable: number;
    amount: number;
}

export type AgingKey = 'current' | 'd30' | 'd60' | 'd90' | 'over';
export type AgingBuckets = Record<AgingKey, number>;

export interface Aging {
    buckets: AgingBuckets;
    clients: { id: number | string; name: string; buckets: AgingBuckets; total: number }[];
}

export interface ClientSales {
    id: string;
    name: string;
    count: number;
    invoiced: number;
    collected: number;
    outstanding: number;
}

export interface MonthRow {
    label: string;
    /** Still to come, with nothing in it yet */
    upcoming: boolean;
    invoiced: number;
    collected: number;
}
