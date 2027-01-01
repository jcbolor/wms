<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes for the Products page search, which also looks up the brand by how it starts and
     * the product code and brand by the words in them. Only MariaDB and MySQL have the word (full-text) indexes.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->index(['customer_id', 'brand'], 'products_customer_id_brand_index');
        });

        if ($this->hasFullText()) {
            Schema::table('products', function (Blueprint $table) {
                $table->fullText(['code'], 'products_code_fulltext');
                $table->fullText(['brand'], 'products_brand_fulltext');
            });
        }
    }

    public function down(): void
    {
        if ($this->hasFullText()) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropFullText('products_code_fulltext');
                $table->dropFullText('products_brand_fulltext');
            });
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_customer_id_brand_index');
        });
    }

    private function hasFullText(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
};
