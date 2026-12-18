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
        Schema::create('lots', function (Blueprint $table) {
            $table->id();
            $table->forCustomer();
            $table->foreignId('sku_id')->constrained()->restrictOnDelete();
            $table->string('lot_no', 60);
            $table->date('expiry_date')->nullable();
            $table->timestamps();

            $table->unique(['sku_id', 'lot_no']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lots');
    }
};
