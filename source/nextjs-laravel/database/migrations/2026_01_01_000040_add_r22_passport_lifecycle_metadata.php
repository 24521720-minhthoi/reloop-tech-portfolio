<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('passport_versions', function (Blueprint $table) {
            $table->uuid('lifecycle_cycle_id')->nullable()->after('passport_id');
            $table->string('status', 30)->default('ACTIVE')->after('version_number');
            $table->timestamp('frozen_at')->nullable()->after('status');
        });

        Schema::table('lifecycle_cycles', function (Blueprint $table) {
            $table->string('status', 30)->default('ACTIVE')->after('current_stage');
            $table->json('snapshot_data')->nullable()->after('status');
        });

        Schema::table('custody_records', function (Blueprint $table) {
            $table->timestamp('anonymized_at')->nullable()->after('holder_id');
        });
    }

    public function down(): void
    {
        Schema::table('custody_records', function (Blueprint $table) {
            $table->dropColumn('anonymized_at');
        });

        Schema::table('lifecycle_cycles', function (Blueprint $table) {
            $table->dropColumn(['status', 'snapshot_data']);
        });

        Schema::table('passport_versions', function (Blueprint $table) {
            $table->dropColumn(['lifecycle_cycle_id', 'status', 'frozen_at']);
        });
    }
};
