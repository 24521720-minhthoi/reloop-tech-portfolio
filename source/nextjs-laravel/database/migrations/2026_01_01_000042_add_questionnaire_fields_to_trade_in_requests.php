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
        Schema::table('trade_in_requests', function (Blueprint $table) {
            $table->string('cosmetic_condition', 50)->nullable()->after('status');
            $table->string('screen_status', 50)->nullable()->after('cosmetic_condition');
            $table->string('battery_status', 50)->nullable()->after('screen_status');
            $table->string('accessories', 50)->nullable()->after('battery_status');
            $table->integer('storage_gb')->nullable()->after('accessories');
            $table->json('summary_selections')->nullable()->after('preliminary_price');
            $table->timestamp('quote_expires_at')->nullable()->after('summary_selections');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('trade_in_requests', function (Blueprint $table) {
            $table->dropColumn([
                'cosmetic_condition',
                'screen_status',
                'battery_status',
                'accessories',
                'storage_gb',
                'summary_selections',
                'quote_expires_at',
            ]);
        });
    }
};
