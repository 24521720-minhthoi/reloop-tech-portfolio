<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('order_returns', function (Blueprint $t) {
            $t->json('carrier_pickup_address')->nullable();
            $t->unsignedInteger('address_version')->default(0);
            $t->timestamp('review_due_at')->nullable();
            $t->timestamp('ship_by')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->json('inspection')->nullable();
            $t->text('evidence_request')->nullable();
            $t->string('external_carrier', 100)->nullable();
            $t->string('external_tracking', 120)->nullable();
            $t->unsignedInteger('shipping_refund_amount')->default(0);
        });
        Schema::table('carrier_shipments', function (Blueprint $t) {
            // order_id stays NULL for reverse parcels: the existing unique outbound order is preserved.
            $t->foreignUuid('order_return_id')->nullable()->constrained('order_returns', 'return_id')->cascadeOnDelete();
            $t->unique(['order_return_id', 'attempt']);
        });
        Schema::create('customer_refunds', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('order_id')->constrained('orders', 'order_id')->cascadeOnDelete();
            $t->foreignUuid('order_return_id')->nullable()->unique()->constrained('order_returns', 'return_id')->cascadeOnDelete();
            $t->foreignUuid('cancellation_id')->nullable()->unique()->constrained('order_cancellations', 'cancellation_id')->cascadeOnDelete();
            $t->unsignedBigInteger('cash_amount');
            $t->unsignedBigInteger('wallet_amount')->default(0);
            $t->string('status', 30)->default('WAITING_DETAILS');
            $t->text('beneficiary')->nullable();
            $t->unsignedInteger('details_version')->default(0);
            $t->foreignUuid('prepared_by')->nullable()->constrained('users', 'user_id');
            $t->uuid('preparation_token')->nullable();
            $t->timestamp('prepared_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->string('bank_reference', 120)->nullable()->unique();
            $t->json('events');
            $t->timestamps();
        });
        Schema::create('after_sales_notifications', function (Blueprint $t) {
            $t->id();
            $t->string('event_key', 150)->unique();
            $t->foreignUuid('order_id')->constrained('orders', 'order_id')->cascadeOnDelete();
            $t->string('title'); $t->text('message'); $t->string('path');
            $t->string('status', 20)->default('PENDING'); $t->timestamps();
        });
    }
    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('customer_refunds')->exists() || \Illuminate\Support\Facades\DB::table('carrier_shipments')->whereNotNull('order_return_id')->exists()) {
            throw new RuntimeException('Không rollback khi đã có lịch sử hoàn tiền hoặc vận đơn hoàn hàng.');
        }
        Schema::dropIfExists('after_sales_notifications'); Schema::dropIfExists('customer_refunds');
        Schema::table('carrier_shipments', function (Blueprint $t) { $t->dropUnique(['order_return_id', 'attempt']); $t->dropConstrainedForeignId('order_return_id'); });
        Schema::table('order_returns', fn (Blueprint $t) => $t->dropColumn(['carrier_pickup_address','address_version','review_due_at','ship_by','received_at','inspection','evidence_request','external_carrier','external_tracking','shipping_refund_amount']));
    }
};
