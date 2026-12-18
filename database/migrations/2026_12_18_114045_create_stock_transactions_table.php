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
        Schema::create('stock_transactions', function (Blueprint $table) {
            $table->id();
            $table->forCustomer();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->string('reference_type', 50)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('stock_transactions')->restrictOnDelete();
            $table->string('idempotency_key', 64);
            $table->foreignId('posted_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('posted_at', 6);
            $table->string('note')->nullable();

            $table->unique(['customer_id', 'idempotency_key']);
            $table->index(['customer_id', 'posted_at']);
            $table->index(['reference_type', 'reference_id']);
        });
        // Append-only, like the audit log: corrections are new reversing transactions.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared("CREATE TRIGGER stock_transactions_no_update BEFORE UPDATE ON stock_transactions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'stock_transactions is append-only'");
            DB::unprepared("CREATE TRIGGER stock_transactions_no_delete BEFORE DELETE ON stock_transactions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'stock_transactions is append-only'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS stock_transactions_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS stock_transactions_no_delete');
        }

        Schema::dropIfExists('stock_transactions');
    }
};
