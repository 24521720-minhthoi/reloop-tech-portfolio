<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_returns', function (Blueprint $table) {
            $table->uuid('return_id')->primary();
            $table->foreignUuid('order_id')->constrained('orders', 'order_id');
            $table->foreignUuid('user_id')->constrained('users', 'user_id');
            $table->foreignUuid('listing_id')->constrained('listings', 'listing_id');
            $table->string('reason', 40);
            $table->text('description');
            $table->string('requested_resolution', 30);
            $table->string('approved_resolution', 30)->nullable();
            $table->string('status', 30)->default('REQUESTED')->index();
            $table->decimal('refund_amount', 15, 0);
            $table->json('evidence_files');
            $table->text('review_note')->nullable();
            $table->string('pickup_method', 40)->nullable();
            $table->text('pickup_address')->nullable();
            $table->string('contact_name', 100)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('tracking_code', 50)->nullable()->unique();
            $table->string('refund_reference', 120)->nullable();
            $table->timestamps();
            $table->index(['order_id', 'listing_id']);
        });
        Schema::create('order_return_events', function (Blueprint $table) {
            $table->uuid('event_id')->primary();
            $table->foreignUuid('return_id')->constrained('order_returns', 'return_id')->cascadeOnDelete();
            $table->string('status', 30);
            $table->text('note');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_return_events');
        Schema::dropIfExists('order_returns');
    }
};
