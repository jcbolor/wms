<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The stock level, in base units per warehouse, below which a low-stock alert is sent.
     * Empty means no alert for that SKU.
     */
    public function up(): void
    {
        Schema::table('skus', function (Blueprint $table) {
            $table->decimal('min_quantity', 18, 4)->nullable()->after('track_expiry');
        });
    }

    public function down(): void
    {
        Schema::table('skus', function (Blueprint $table) {
            $table->dropColumn('min_quantity');
        });
    }
};
