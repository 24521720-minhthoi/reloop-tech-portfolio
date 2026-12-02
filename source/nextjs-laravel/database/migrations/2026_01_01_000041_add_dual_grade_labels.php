<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grading_policies', function (Blueprint $table) {
            $table->string('grade_label_international', 100)->nullable()->after('grade_code');
            $table->string('grade_label_vn', 100)->nullable()->after('grade_label_international');
        });
    }

    public function down(): void
    {
        Schema::table('grading_policies', function (Blueprint $table) {
            $table->dropColumn(['grade_label_international', 'grade_label_vn']);
        });
    }
};
