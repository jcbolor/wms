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
        Schema::create('sku_units', function (Blueprint $table) {
            $table->id();
            $table->forCustomer();
            $table->foreignId('sku_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uom_id')->constrained('units_of_measure')->restrictOnDelete();
            $table->decimal('factor', 18, 4);
            $table->string('barcode', 64)->nullable();
            $table->timestamps();

            $table->unique(['sku_id', 'uom_id']);
            $table->unique(['customer_id', 'barcode']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sku_units');
    }
};
