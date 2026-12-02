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
        Schema::create('device_passports', function (Blueprint $table) {
            $table->uuid('passport_id')->primary();
            $table->foreignUuid('device_unit_id')->unique()->constrained('device_units', 'device_unit_id')->cascadeOnDelete();
            $table->integer('current_version')->default(1);
            $table->string('status', 30);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('device_passports');
    }
};
