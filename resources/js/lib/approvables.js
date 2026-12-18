/** Where to open the document behind an approval request. */
export function approvableRoute(approval) {
    return {
        receipt: { name: 'receipt', params: { id: approval.approvable_id } },
        cycle_count: { name: 'cycle-count', params: { id: approval.approvable_id } },
        stock_request: { name: 'stock-request', params: { id: approval.approvable_id } },
        transfer_request: { name: 'transfers' },
        inventory_adjustment: { name: 'adjustments' },
        stock_return: { name: 'returns' },
    }[approval.approvable_type] ?? null;
}
