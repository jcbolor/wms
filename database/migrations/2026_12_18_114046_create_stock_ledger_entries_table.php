<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stock_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->forCustomer();
            $table->foreignId('stock_transaction_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('sku_id')->constrained()->restrictOnDelete();
            $table->foreignId('lot_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('stock_status', 20);
            $table->decimal('quantity', 18, 4);
            $table->foreignId('entered_uom_id')->nullable()->constrained('units_of_measure')->restrictOnDelete();
            $table->decimal('entered_quantity', 18, 4)->nullable();
            $table->decimal('unit_cost', 18, 4)->nullable();
            $table->dateTime('posted_at', 6);

            $table->index(['customer_id', 'sku_id', 'posted_at']);
            $table->index(['customer_id', 'location_id', 'posted_at']);
        });
        // Append-only, like the audit log: corrections are new reversing transactions.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared("CREATE TRIGGER stock_ledger_entries_no_update BEFORE UPDATE ON stock_ledger_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'stock_ledger_entries is append-only'");
            DB::unprepared("CREATE TRIGGER stock_ledger_entries_no_delete BEFORE DELETE ON stock_ledger_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'stock_ledger_entries is append-only'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS stock_ledger_entries_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS stock_ledger_entries_no_delete');
        }

        Schema::dropIfExists('stock_ledger_entries');
    }
};
