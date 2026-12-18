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
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->forCustomer();
            $table->string('action', 50);
            $table->string('approvable_type', 50);
            $table->unsignedBigInteger('approvable_id');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approval_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('rule_version');
            // The steps as they were when the request was made, so later rule changes don't move the goalposts.
            $table->json('steps');
            $table->string('status', 20);
            $table->unsignedTinyInteger('current_step')->default(1);
            $table->timestamp('step_started_at')->nullable();
            $table->decimal('quantity', 18, 4)->default(0);
            $table->decimal('value', 18, 2)->nullable();
            $table->string('summary');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status']);
            $table->index(['approvable_type', 'approvable_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
    }
};
