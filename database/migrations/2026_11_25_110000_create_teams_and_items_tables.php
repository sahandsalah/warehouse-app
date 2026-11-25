<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master data (spec section 8). Items and teams are never hard-deleted once used;
 * they are deactivated so they disappear from new forms but stay in history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_other')->default(false);   // the fixed "Other" option (asks for a typed name)
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();          // English only (Phase 0 decision #5)
            $table->string('unit', 10)->default('pcs');     // 'pcs' (whole numbers) or 'm' (decimals allowed)
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
        Schema::dropIfExists('teams');
    }
};
