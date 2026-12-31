<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes for the search box in the top bar. It looks up each field by how it starts within one company,
     * and codes and names by the words in them. Only MariaDB and MySQL have the word (full-text) indexes.
     */
    public function up(): void
    {
        if ($this->hasFullText()) {
            Schema::table('skus', function (Blueprint $table) {
                $table->fullText(['code'], 'skus_code_fulltext');
            });
            Schema::table('products', function (Blueprint $table) {
                $table->fullText(['name'], 'products_name_fulltext');
            });
            Schema::table('receipts', function (Blueprint $table) {
                $table->fullText(['reference', 'supplier_name'], 'receipts_reference_supplier_name_fulltext');
            });
            Schema::table('stores', function (Blueprint $table) {
                $table->fullText(['name'], 'stores_name_fulltext');
            });
            Schema::table('users', function (Blueprint $table) {
                $table->fullText(['name'], 'users_name_fulltext');
            });
        }

        Schema::table('products', function (Blueprint $table) {
            $table->index(['customer_id', 'name'], 'products_customer_id_name_index');
        });
        Schema::table('locations', function (Blueprint $table) {
            $table->index(['customer_id', 'code'], 'locations_customer_id_code_index');
        });
        Schema::table('receipts', function (Blueprint $table) {
            $table->index(['customer_id', 'reference'], 'receipts_customer_id_reference_index');
        });
        Schema::table('receipts', function (Blueprint $table) {
            $table->index(['customer_id', 'supplier_name'], 'receipts_customer_id_supplier_name_index');
        });
        Schema::table('stores', function (Blueprint $table) {
            $table->index(['customer_id', 'name'], 'stores_customer_id_name_index');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->index(['customer_id', 'name'], 'users_customer_id_name_index');
        });
    }

    public function down(): void
    {
        if ($this->hasFullText()) {
            Schema::table('skus', function (Blueprint $table) {
                $table->dropFullText('skus_code_fulltext');
            });
            Schema::table('products', function (Blueprint $table) {
                $table->dropFullText('products_name_fulltext');
            });
            Schema::table('receipts', function (Blueprint $table) {
                $table->dropFullText('receipts_reference_supplier_name_fulltext');
            });
            Schema::table('stores', function (Blueprint $table) {
                $table->dropFullText('stores_name_fulltext');
            });
            Schema::table('users', function (Blueprint $table) {
                $table->dropFullText('users_name_fulltext');
            });
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_customer_id_name_index');
        });
        Schema::table('locations', function (Blueprint $table) {
            $table->dropIndex('locations_customer_id_code_index');
        });
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropIndex('receipts_customer_id_reference_index');
        });
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropIndex('receipts_customer_id_supplier_name_index');
        });
        Schema::table('stores', function (Blueprint $table) {
            $table->dropIndex('stores_customer_id_name_index');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_customer_id_name_index');
        });
    }

    private function hasFullText(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
};
