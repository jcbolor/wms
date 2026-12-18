<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->forCustomer();
            $table->foreignId('receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sku_id')->constrained()->restrictOnDelete();
            // Quantities are in this unit; factor converts them to the SKU's base unit.
            $table->foreignId('uom_id')->constrained('units_of_measure')->restrictOnDelete();
            $table->decimal('factor', 18, 4)->default(1);
            $table->decimal('expected_quantity', 18, 4)->nullable();
            $table->decimal('received_quantity', 18, 4)->nullable();
            $table->decimal('checked_quantity', 18, 4)->nullable();
            $table->decimal('rejected_quantity', 18, 4)->nullable();
            $table->string('reject_reason')->nullable();
            $table->string('lot_no', 60)->nullable();
            $table->date('expiry_date')->nullable();
            $table->decimal('unit_cost', 18, 4)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('receipt_lines');
    }
};
