<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes for the dashboard and the bell, which every signed-in user reloads each minute.
     */
    public function up(): void
    {
        // "Boxes to verify" reads sealed packages only, not every package ever packed.
        Schema::table('packages', function (Blueprint $table) {
            $table->index(['customer_id', 'status'], 'packages_customer_id_status_index');
        });

        // "Received today" reads today's completed receipts, not every completed receipt.
        Schema::table('receipts', function (Blueprint $table) {
            $table->index(['customer_id', 'status', 'completed_at'], 'receipts_completed_index');
        });

        // "Delivered today" reads today's delivered requests, not every delivered request.
        Schema::table('stock_requests', function (Blueprint $table) {
            $table->index(['customer_id', 'status', 'delivered_at'], 'stock_requests_delivered_index');
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropIndex('packages_customer_id_status_index');
        });
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropIndex('receipts_completed_index');
        });
        Schema::table('stock_requests', function (Blueprint $table) {
            $table->dropIndex('stock_requests_delivered_index');
        });
    }
};
