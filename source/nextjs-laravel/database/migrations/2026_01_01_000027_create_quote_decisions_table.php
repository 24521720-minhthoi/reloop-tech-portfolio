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
        Schema::create('quote_decisions', function (Blueprint $table) {
            $table->uuid('decision_id')->primary();
            $table->foreignUuid('valuation_id')->constrained('valuations', 'valuation_id')->cascadeOnDelete();
            $table->string('user_decision', 20);
            $table->timestamp('decided_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quote_decisions');
    }
};
