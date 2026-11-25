<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transactions (spec sections 5, 6, 10). The tables are created in Phase 1;
 * the form and workflow that use them arrive in Phases 2 and 3.
 *
 * Stock is never stored: it is calculated from approved transaction lines (section 7),
 * so the indexes below are built for those sums.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->nullable()->unique();   // WH-2026-000123, given at first Submit
            $table->string('type', 10);                               // import | export | return
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->string('other_team_name', 100)->nullable();
            $table->string('imported_from', 150)->nullable();
            $table->date('transaction_date');
            $table->string('receipt_image_path')->nullable();
            $table->string('status', 10)->default('draft');           // draft | pending | approved | rejected
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'type', 'transaction_date']);
            $table->index(['team_id', 'status']);
            $table->index(['created_by', 'status']);
        });

        Schema::create('transaction_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('transactions')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('quantity', 12, 2);                       // decimals only for items in metres
            $table->timestamps();

            $table->unique(['transaction_id', 'item_id']);
            $table->index(['item_id', 'transaction_id']);
        });

        Schema::create('transaction_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('transactions')->cascadeOnDelete();
            $table->string('from_status', 10)->nullable();
            $table->string('to_status', 10);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('comment', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['transaction_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_status_history');
        Schema::dropIfExists('transaction_lines');
        Schema::dropIfExists('transactions');
    }
};
