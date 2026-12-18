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
        Schema::create('approval_rule_steps', function (Blueprint $table) {
            $table->id();
            $table->forCustomer();
            $table->foreignId('approval_rule_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('sequence');
            $table->foreignId('role_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('sla_minutes')->nullable();
            $table->foreignId('escalate_to_role_id')->nullable()->constrained('roles')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['approval_rule_id', 'sequence']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('approval_rule_steps');
    }
};
