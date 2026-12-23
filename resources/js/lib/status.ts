export const statusLabels: Record<string, string> = {
    draft: 'Draft',
    sent: 'Sent',
    viewed: 'Viewed',
    partial: 'Partly paid',
    paid: 'Paid',
    overdue: 'Overdue',
    void: 'Void',
    // Estimates
    accepted: 'Accepted',
    declined: 'Declined',
    expired: 'Expired',
    converted: 'Invoiced',
};

/** What the quantity column is called (Invoice::QUANTITY_LABELS). */
export const quantityLabels: Record<string, string> = { qty: 'Qty', hours: 'Hours', days: 'Days' };
