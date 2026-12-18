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
        Schema::create('dispatches', function (Blueprint $table) {
            $table->id();
            $table->forCustomer();
            $table->foreignId('stock_request_id')->constrained()->restrictOnDelete();
            $table->string('dispatch_no', 30);
            // Only what the delivery needs (Data Privacy Act: collect the minimum).
            $table->string('driver_name');
            $table->string('vehicle_plate', 20);
            $table->string('helper_name')->nullable();
            $table->foreignId('dispatched_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('dispatched_at');
            $table->timestamps();

            $table->unique(['customer_id', 'dispatch_no']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dispatches');
    }
};
