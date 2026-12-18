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
        Schema::create('stock_requests', function (Blueprint $table) {
            $table->id();
            $table->forCustomer();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('request_no', 30);
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->date('needed_by')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('allocated_at')->nullable();
            $table->timestamp('picked_at')->nullable();
            $table->timestamp('packed_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->unique(['customer_id', 'request_no']);
            $table->index(['customer_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_requests');
    }
};
