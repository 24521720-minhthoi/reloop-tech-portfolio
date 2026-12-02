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
        Schema::create('valuations', function (Blueprint $table) {
            $table->uuid('valuation_id')->primary();
            $table->foreignUuid('inspection_id')->constrained('inspections', 'inspection_id')->cascadeOnDelete();
            $table->decimal('final_price', 15, 0);
            $table->timestamp('expired_at');
            $table->string('status', 30);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('valuations');
    }
};
