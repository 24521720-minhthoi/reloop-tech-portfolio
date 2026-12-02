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
        Schema::create('device_identifiers', function (Blueprint $table) {
            $table->uuid('identifier_id')->primary();
            $table->foreignUuid('device_unit_id')->constrained('device_units', 'device_unit_id')->cascadeOnDelete();
            $table->string('serial_number', 100)->unique()->nullable();
            $table->string('imei', 100)->unique()->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('device_identifiers');
    }
};
