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
        // 1. Update trade_in_requests with logistics delivery method and tracking code
        Schema::table('trade_in_requests', function (Blueprint $table) {
            $table->string('delivery_method', 50)->default('DOOR_TO_DOOR_PICKUP')->after('status');
            $table->text('pickup_address')->nullable()->after('delivery_method');
            $table->string('pickup_contact_name', 100)->nullable()->after('pickup_address');
            $table->string('pickup_contact_phone', 30)->nullable()->after('pickup_contact_name');
            $table->string('tracking_code', 50)->nullable()->index()->after('pickup_contact_phone');
            $table->string('logistics_status', 50)->default('PICKUP_SCHEDULED')->after('tracking_code');
        });

        // 2. Update custody_records with request_id and status
        Schema::table('custody_records', function (Blueprint $table) {
            $table->foreignUuid('request_id')->nullable()->after('device_unit_id')->constrained('trade_in_requests', 'request_id')->cascadeOnDelete();
            $table->string('status', 30)->default('IN_CUSTODY')->after('holder_id');
        });

        // 3. Update quote_decisions with rejection_reason and audit_note
        Schema::table('quote_decisions', function (Blueprint $table) {
            $table->string('rejection_reason', 255)->nullable()->after('user_decision');
            $table->text('audit_note')->nullable()->after('rejection_reason');
        });

        // 4. Create reverse_shipments table for Shopee Reverse Logistics
        Schema::create('reverse_shipments', function (Blueprint $table) {
            $table->uuid('shipment_id')->primary();
            $table->foreignUuid('request_id')->constrained('trade_in_requests', 'request_id')->cascadeOnDelete();
            $table->foreignUuid('valuation_id')->nullable()->constrained('valuations', 'valuation_id')->nullOnDelete();
            $table->string('tracking_code', 50)->unique();
            $table->string('carrier_name', 100)->default('Shopee Xpress / ReLoop Logistics');
            $table->string('recipient_name', 100);
            $table->string('recipient_phone', 30);
            $table->text('return_address');
            $table->string('rejection_reason', 255)->nullable();
            $table->string('status', 30)->default('RETURN_PENDING');
            $table->text('audit_note')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });

        // 5. Create trade_in_trackings table for Real-time timeline tracking
        Schema::create('trade_in_trackings', function (Blueprint $table) {
            $table->uuid('tracking_id')->primary();
            $table->foreignUuid('request_id')->constrained('trade_in_requests', 'request_id')->cascadeOnDelete();
            $table->string('tracking_code', 50)->index();
            $table->string('status', 50);
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->string('location', 100)->nullable();
            $table->timestamp('event_time');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trade_in_trackings');
        Schema::dropIfExists('reverse_shipments');

        Schema::table('quote_decisions', function (Blueprint $table) {
            $table->dropColumn(['rejection_reason', 'audit_note']);
        });

        Schema::table('custody_records', function (Blueprint $table) {
            $table->dropForeign(['request_id']);
            $table->dropColumn(['request_id', 'status']);
        });

        Schema::table('trade_in_requests', function (Blueprint $table) {
            $table->dropColumn([
                'delivery_method',
                'pickup_address',
                'pickup_contact_name',
                'pickup_contact_phone',
                'tracking_code',
                'logistics_status',
            ]);
        });
    }
};
