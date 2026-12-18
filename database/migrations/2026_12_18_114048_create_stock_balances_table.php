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
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->forCustomer();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('sku_id')->constrained()->restrictOnDelete();
            // 0 = no lot. Not a foreign key, so the unique key below also covers stock without lots.
            $table->unsignedBigInteger('lot_id')->default(0);
            $table->string('stock_status', 20);
            $table->decimal('quantity', 18, 4)->default(0);
            $table->boolean('is_virtual')->default(false);
            $table->unsignedInteger('version')->default(0);
            $table->dateTime('stocked_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->unique(['location_id', 'sku_id', 'lot_id', 'stock_status'], 'stock_balances_key');
            $table->index(['customer_id', 'sku_id']);
            $table->index(['customer_id', 'warehouse_id', 'location_id']);
        });

        // A real location can never hold less than nothing, even if application code is wrong.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE stock_balances ADD CONSTRAINT stock_balances_not_negative CHECK (is_virtual = 1 OR quantity >= 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_balances');
    }
};
