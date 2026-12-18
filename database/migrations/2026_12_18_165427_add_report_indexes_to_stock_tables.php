<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes found by timing the reports and dashboard against 20,000 SKUs and 800,000 ledger lines.
     */
    public function up(): void
    {
        // Stock on hand and the dashboard read physical stock per warehouse and SKU; this index
        // holds every column they need, so the table rows are not read at all.
        Schema::table('stock_balances', function (Blueprint $table) {
            $table->index(['customer_id', 'is_virtual', 'warehouse_id', 'sku_id', 'quantity', 'stock_status'], 'stock_balances_on_hand_index');
        });

        // Average cost reads only the receipt lines that carry a cost, not the whole ledger.
        Schema::table('stock_ledger_entries', function (Blueprint $table) {
            $table->index(['customer_id', 'unit_cost', 'sku_id', 'quantity'], 'stock_ledger_entries_cost_index');
        });
    }

    public function down(): void
    {
        Schema::table('stock_balances', function (Blueprint $table) {
            $table->dropIndex('stock_balances_on_hand_index');
        });
        Schema::table('stock_ledger_entries', function (Blueprint $table) {
            $table->dropIndex('stock_ledger_entries_cost_index');
        });
    }
};
