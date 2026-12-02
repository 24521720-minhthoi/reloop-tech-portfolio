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
        Schema::create('passport_versions', function (Blueprint $table) {
            $table->uuid('version_id')->primary();
            $table->foreignUuid('passport_id')->constrained('device_passports', 'passport_id')->cascadeOnDelete();
            $table->integer('version_number');
            $table->json('snapshot_data');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('passport_versions');
    }
};
