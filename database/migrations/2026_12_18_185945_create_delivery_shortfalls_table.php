<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What is done about stock a store did not receive: once approved, the missing units are
     * written off as lost and, if asked, sent again on a new request.
     */
    public function up(): void
    {
        Schema::create('delivery_shortfalls', function (Blueprint $table) {
            $table->id();
            $table->forCustomer();
            $table->foreignId('stock_request_id')->constrained()->restrictOnDelete();
            $table->boolean('resend');
            $table->string('note')->nullable();
            $table->string('status', 20);
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('resend_request_id')->nullable()->constrained('stock_requests')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'stock_request_id']);
        });

        // Each short package line is settled by one shortfall at a time; a rejected one lets go.
        Schema::table('package_items', function (Blueprint $table) {
            $table->foreignId('delivery_shortfall_id')->nullable()->after('received_quantity')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('package_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('delivery_shortfall_id');
        });
        Schema::dropIfExists('delivery_shortfalls');
    }
};
