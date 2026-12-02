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
        Schema::create('lifecycle_cycles', function (Blueprint $table) {
            $table->uuid('cycle_id')->primary();
            $table->foreignUuid('device_unit_id')->constrained('device_units', 'device_unit_id')->cascadeOnDelete();
            $table->integer('cycle_number')->default(1);
            $table->string('current_stage', 50);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lifecycle_cycles');
    }
};
