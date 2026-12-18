<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The movements report lists a company's newest postings first; this index lets the
     * database read them in that order instead of sorting the whole ledger.
     */
    public function up(): void
    {
        Schema::table('stock_ledger_entries', function (Blueprint $table) {
            $table->index(['customer_id', 'posted_at', 'id'], 'stock_ledger_entries_customer_posted_index');
        });
    }

    public function down(): void
    {
        Schema::table('stock_ledger_entries', function (Blueprint $table) {
            $table->dropIndex('stock_ledger_entries_customer_posted_index');
        });
    }
};
