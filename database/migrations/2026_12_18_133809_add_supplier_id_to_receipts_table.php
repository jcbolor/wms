<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Receipts point at a supplier record. Supplier names already typed on receipts become
     * supplier records, and those receipts are linked to them. supplier_name stays as the
     * name at the time of receiving.
     */
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('reference')->constrained('suppliers');
        });

        $typed = DB::table('receipts')
            ->whereNotNull('supplier_name')
            ->where('supplier_name', '!=', '')
            ->select('customer_id', 'supplier_name')
            ->distinct()
            ->get();

        foreach ($typed as $row) {
            $base = Str::limit(Str::upper(Str::slug($row->supplier_name)), 16, '') ?: 'SUPPLIER';
            $code = $base;
            for ($suffix = 2; DB::table('suppliers')->where('customer_id', $row->customer_id)->where('code', $code)->exists(); $suffix++) {
                $code = "{$base}-{$suffix}";
            }

            $supplierId = DB::table('suppliers')->insertGetId([
                'customer_id' => $row->customer_id,
                'code' => $code,
                'name' => $row->supplier_name,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('receipts')
                ->where('customer_id', $row->customer_id)
                ->where('supplier_name', $row->supplier_name)
                ->update(['supplier_id' => $supplierId]);
        }
    }

    public function down(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });
    }
};
