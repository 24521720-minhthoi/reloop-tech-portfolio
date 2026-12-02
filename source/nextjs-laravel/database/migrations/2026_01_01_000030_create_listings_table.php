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
        Schema::create('listings', function (Blueprint $table) {
            $table->uuid('listing_id')->primary();
            $table->foreignUuid('device_unit_id')->constrained('device_units', 'device_unit_id')->cascadeOnDelete();
            $table->foreignUuid('passport_version_id')->constrained('passport_versions', 'version_id')->cascadeOnDelete();
            $table->string('title', 255);
            $table->decimal('price', 15, 0);
            $table->string('status', 30);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('listings');
    }
};
