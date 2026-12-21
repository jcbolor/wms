<?php

namespace App\Support\Demo;

use App\Models\Customer;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clears a company's stock and documents (and, unless kept, its master data) so it can start
 * real work on a clean slate after demos. Accounts, roles, approval rules, settings and the
 * audit log stay.
 *
 * The stock ledger refuses deletes at the database level; the lock is lifted only for the
 * duration of the delete and always put back, even when the delete fails.
 */
class ResetData
{
    /**
     * Stock and every warehouse document, children first.
     */
    private const DOCUMENTS = [
        'approval_decisions', 'approval_requests', 'stock_reservations',
        'stock_ledger_entries', 'stock_transactions', 'stock_balances',
        'receipt_lines', 'receipts', 'transfer_requests', 'inventory_adjustments',
        'cycle_count_lines', 'cycle_counts', 'package_items', 'delivery_shortfalls', 'packages', 'dispatches',
        'stock_request_lines', 'stock_requests', 'stock_return_lines', 'stock_returns',
    ];

    /**
     * Products, warehouses and the lists they use.
     */
    private const MASTER_DATA = [
        'sku_units', 'lots', 'skus', 'products', 'locations', 'warehouses',
        'stores', 'suppliers', 'adjustment_reasons', 'units_of_measure',
    ];

    /**
     * The ledger's append-only lock, as the stock ledger migrations create it.
     */
    private const LOCKED_TABLES = ['stock_transactions', 'stock_ledger_entries'];

    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * @return array<string, int> rows deleted, by table
     */
    public function reset(Customer $customer, bool $keepMasterData = false): array
    {
        $tables = $keepMasterData ? self::DOCUMENTS : [...self::DOCUMENTS, ...self::MASTER_DATA];
        $deleted = [];

        $this->liftLedgerLock();
        Schema::disableForeignKeyConstraints();

        try {
            DB::transaction(function () use ($tables, $customer, &$deleted): void {
                foreach ($tables as $table) {
                    $deleted[$table] = DB::table($table)->where('customer_id', $customer->id)->delete();
                }

                // Saved notifications point at the documents just deleted.
                $deleted['notifications'] = DB::table('notifications')
                    ->where('notifiable_type', (new User)->getMorphClass())
                    ->whereIn('notifiable_id', User::query()->where('customer_id', $customer->id)->select('id'))
                    ->delete();

                // Numbering starts again at 1; the prefixes chosen in Settings stay.
                DB::table('document_sequences')->where('customer_id', $customer->id)->update(['next_number' => 1]);
            });
        } finally {
            Schema::enableForeignKeyConstraints();
            $this->restoreLedgerLock();
        }

        $this->auditLogger->record('data.reset', $customer->id, $customer, [], [
            'kept_master_data' => $keepMasterData,
            'deleted' => array_filter($deleted),
        ]);

        return $deleted;
    }

    private function liftLedgerLock(): void
    {
        if (! $this->usesTriggers()) {
            return;
        }

        foreach (self::LOCKED_TABLES as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_update");
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_delete");
        }
    }

    private function restoreLedgerLock(): void
    {
        if (! $this->usesTriggers()) {
            return;
        }

        foreach (self::LOCKED_TABLES as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_update");
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_delete");
            DB::unprepared("CREATE TRIGGER {$table}_no_update BEFORE UPDATE ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only'");
            DB::unprepared("CREATE TRIGGER {$table}_no_delete BEFORE DELETE ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only'");
        }
    }

    private function usesTriggers(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
}
