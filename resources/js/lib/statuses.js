/** Chip colours per document status, shared across lists and detail pages. */
export const receiptStatusColor = { draft: 'info', counted: 'secondary', discrepancy: 'warning', completed: 'success', cancelled: 'default' };
export const requestStatusColor = { pending_approval: 'warning', approved: 'info', completed: 'success', rejected: 'error', cancelled: 'default' };
export const countStatusColor = { open: 'info', recount: 'warning', pending_approval: 'warning', posted: 'success', cancelled: 'default' };
export const stockRequestStatusColor = {
    pending_approval: 'warning', backordered: 'warning', allocated: 'info', picking: 'info', picked: 'secondary', packed: 'secondary',
    dispatched: 'primary', delivered: 'success', rejected: 'error', cancelled: 'default',
};
