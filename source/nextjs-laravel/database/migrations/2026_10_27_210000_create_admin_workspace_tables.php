<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->string('image_url', 1000)->nullable();
            $table->text('description')->nullable();
        });
        Schema::table('payouts', function (Blueprint $table) {
            $table->string('payment_reference', 255)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->uuid('approved_by')->nullable();
        });
        Schema::create('order_fulfillments', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('order_id')->unique()->constrained('orders', 'order_id');
            $table->string('status')->default('UNFULFILLED');
            $table->string('carrier')->nullable();
            $table->string('tracking_code')->nullable();
            $table->string('recipient_name')->nullable();
            $table->string('recipient_phone', 30)->nullable();
            $table->text('delivery_address')->nullable();
            $table->json('events')->nullable();
            $table->timestamps();
        });
        Schema::create('store_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_settings');
        Schema::dropIfExists('order_fulfillments');
        Schema::table('payouts', fn (Blueprint $table) => $table->dropColumn(['payment_reference', 'paid_at', 'approved_by']));
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn(['image_url', 'description']));
    }
};
