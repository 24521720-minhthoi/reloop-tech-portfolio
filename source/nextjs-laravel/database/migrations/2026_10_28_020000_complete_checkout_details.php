<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->json('shipping_address')->nullable();
            $table->string('contact_email')->nullable();
            $table->text('customer_note')->nullable();
            $table->string('shipping_method', 30)->nullable();
            $table->decimal('subtotal', 15, 0)->nullable();
            $table->decimal('shipping_fee', 15, 0)->default(0);
            $table->string('payment_method', 30)->nullable();
            $table->timestamp('payment_expires_at')->nullable();
            $table->uuid('checkout_key')->nullable();
            $table->string('checkout_hash', 64)->nullable();
            $table->timestamp('confirmation_sent_at')->nullable();
            $table->timestamp('receipt_sent_at')->nullable();
            $table->string('email_status', 30)->nullable();
            $table->unique(['buyer_id', 'checkout_key']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['buyer_id', 'checkout_key']);
            $table->dropColumn(['shipping_address', 'contact_email', 'customer_note', 'shipping_method', 'subtotal', 'shipping_fee', 'payment_method', 'payment_expires_at', 'checkout_key', 'checkout_hash', 'confirmation_sent_at', 'receipt_sent_at', 'email_status']);
        });
    }
};
