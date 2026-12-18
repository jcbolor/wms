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
        Schema::create('stock_request_lines', function (Blueprint $table) {
            $table->id();
            $table->forCustomer();
            $table->foreignId('stock_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sku_id')->constrained()->restrictOnDelete();
            // All quantities are in the SKU's base unit.
            $table->decimal('quantity', 18, 4);
            $table->decimal('allocated_quantity', 18, 4)->default(0);
            $table->decimal('picked_quantity', 18, 4)->default(0);
            $table->decimal('packed_quantity', 18, 4)->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_request_lines');
    }
};
