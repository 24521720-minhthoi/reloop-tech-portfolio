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
        Schema::create('custody_records', function (Blueprint $table) {
            $table->uuid('custody_id')->primary();
            $table->foreignUuid('device_unit_id')->nullable()->constrained('device_units', 'device_unit_id')->cascadeOnDelete();
            $table->string('holder_type', 30);
            $table->uuid('holder_id');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custody_records');
    }
};
