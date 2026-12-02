<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        if (DB::table('payouts')->select('payment_reference')->whereNotNull('payment_reference')->groupBy('payment_reference')->havingRaw('COUNT(*) > 1')->exists()) throw new RuntimeException('Review duplicate payout references before adding the unique constraint.');
        Schema::table('trade_in_requests', function (Blueprint $t) {
            $t->text('payout_details')->nullable();
            $t->unsignedInteger('payout_details_version')->default(0);
        });
        Schema::table('payouts', function (Blueprint $t) {
            $t->text('beneficiary')->nullable();
            $t->unsignedInteger('details_version')->default(0);
            $t->uuid('preparation_token')->nullable();
            $t->timestamp('prepared_at')->nullable();
            $t->foreignUuid('prepared_by')->nullable()->constrained('users', 'user_id');
            $t->foreignUuid('device_unit_id')->nullable()->constrained('device_units', 'device_unit_id');
            $t->timestamp('notification_sent_at')->nullable();
            $t->timestamp('receipt_sent_at')->nullable();
            $t->string('email_status', 20)->default('PENDING');
            $t->unique('payment_reference');
        });
        Schema::create('trade_in_payout_events', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('request_id')->constrained('trade_in_requests', 'request_id')->cascadeOnDelete();
            $t->foreignUuid('payout_id')->nullable()->constrained('payouts', 'payout_id')->cascadeOnDelete();
            $t->foreignUuid('actor_id')->constrained('users', 'user_id');
            $t->string('action', 40); $t->string('note', 1000); $t->timestamp('created_at');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('trade_in_payout_events');
        Schema::table('payouts', function (Blueprint $t) {
            $t->dropConstrainedForeignId('prepared_by'); $t->dropConstrainedForeignId('device_unit_id'); $t->dropUnique(['payment_reference']);
            $t->dropColumn(['beneficiary','details_version','preparation_token','prepared_at','notification_sent_at','receipt_sent_at','email_status']);
        });
        Schema::table('trade_in_requests', fn (Blueprint $t) => $t->dropColumn(['payout_details','payout_details_version']));
    }
};
