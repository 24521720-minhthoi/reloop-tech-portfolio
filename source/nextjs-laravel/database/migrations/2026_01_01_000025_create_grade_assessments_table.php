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
        Schema::create('grade_assessments', function (Blueprint $table) {
            $table->uuid('assessment_id')->primary();
            $table->foreignUuid('inspection_id')->constrained('inspections', 'inspection_id')->cascadeOnDelete();
            $table->foreignId('policy_id')->constrained('grading_policies', 'policy_id')->cascadeOnDelete();
            $table->string('grade_code', 20);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('grade_assessments');
    }
};
