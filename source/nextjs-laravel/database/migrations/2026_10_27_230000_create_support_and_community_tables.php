<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspection_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('request_id')->constrained('trade_in_requests', 'request_id');
            $table->foreignUuid('sender_id')->constrained('users', 'user_id');
            $table->string('sender_role', 20);
            $table->uuid('client_id');
            $table->text('body')->nullable();
            $table->json('attachments');
            $table->timestamps();
            $table->unique(['request_id', 'sender_id', 'client_id'], 'inspection_chat_client_unique');
            $table->index(['request_id', 'id']);
        });
        Schema::create('inspection_chat_presence', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('request_id')->constrained('trade_in_requests', 'request_id');
            $table->foreignUuid('user_id')->constrained('users', 'user_id');
            $table->timestamp('last_seen_at');
            $table->unsignedBigInteger('last_read_id')->default(0);
            $table->unique(['request_id', 'user_id']);
        });
        Schema::create('inspection_media', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('inspection_id')->constrained('inspections', 'inspection_id');
            $table->foreignUuid('user_id')->constrained('users', 'user_id');
            $table->text('note');
            $table->json('attachments');
            $table->timestamps();
        });
        Schema::create('product_reviews', function (Blueprint $table) {
            $table->uuid('review_id')->primary();
            $table->foreignUuid('user_id')->constrained('users', 'user_id');
            $table->foreignUuid('order_item_id')->unique()->constrained('order_items', 'order_item_id');
            $table->foreignUuid('listing_id')->constrained('listings', 'listing_id');
            $table->unsignedBigInteger('model_id');
            $table->unsignedTinyInteger('rating');
            $table->string('title', 160);
            $table->text('body');
            $table->json('media');
            $table->string('status', 20)->default('PENDING')->index();
            $table->text('moderation_note')->nullable();
            $table->uuid('moderated_by')->nullable();
            $table->timestamp('moderated_at')->nullable();
            $table->text('official_reply')->nullable();
            $table->uuid('replied_by')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();
            $table->index(['model_id', 'status']);
        });
        Schema::create('disputes', function (Blueprint $table) {
            $table->uuid('dispute_id')->primary();
            $table->string('case_code', 30)->unique();
            $table->foreignUuid('user_id')->constrained('users', 'user_id');
            $table->string('kind', 3);
            $table->foreignUuid('order_id')->nullable()->constrained('orders', 'order_id');
            $table->foreignUuid('listing_id')->nullable()->constrained('listings', 'listing_id');
            $table->foreignUuid('request_id')->nullable()->constrained('trade_in_requests', 'request_id');
            $table->foreignUuid('inspection_id')->nullable()->constrained('inspections', 'inspection_id');
            $table->string('active_key', 150)->nullable()->unique();
            $table->string('reason', 40);
            $table->string('title', 160);
            $table->text('description');
            $table->json('evidence');
            $table->string('priority', 10)->default('MEDIUM');
            $table->string('status', 20)->default('OPEN')->index();
            $table->uuid('assigned_admin_id')->nullable();
            $table->string('resolution_type', 30)->nullable();
            $table->text('resolution_note')->nullable();
            $table->foreignUuid('order_return_id')->nullable()->constrained('order_returns', 'return_id');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
        Schema::create('dispute_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('dispute_id')->constrained('disputes', 'dispute_id');
            $table->foreignUuid('user_id')->constrained('users', 'user_id');
            $table->unique(['dispute_id', 'user_id']);
        });
        Schema::create('dispute_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('dispute_id')->constrained('disputes', 'dispute_id');
            $table->foreignUuid('sender_id')->constrained('users', 'user_id');
            $table->string('sender_role', 20);
            $table->uuid('client_id');
            $table->text('body')->nullable();
            $table->json('attachments');
            $table->timestamps();
            $table->unique(['dispute_id', 'sender_id', 'client_id'], 'dispute_message_client_unique');
        });
        Schema::create('wallet_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->unique()->constrained('users', 'user_id');
            $table->unsignedBigInteger('balance')->default(0);
            $table->timestamps();
        });
        Schema::create('compensation_vouchers', function (Blueprint $table) {
            $table->uuid('voucher_id')->primary();
            $table->foreignUuid('dispute_id')->unique()->constrained('disputes', 'dispute_id');
            $table->foreignUuid('user_id')->constrained('users', 'user_id');
            $table->string('code', 40)->unique();
            $table->unsignedBigInteger('amount');
            $table->string('status', 20)->default('ISSUED');
            $table->timestamp('expires_at');
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('wallet_entries', function (Blueprint $table) {
            $table->uuid('entry_id')->primary();
            $table->foreignId('wallet_account_id')->constrained('wallet_accounts');
            $table->foreignUuid('dispute_id')->unique()->constrained('disputes', 'dispute_id');
            $table->foreignUuid('voucher_id')->nullable()->constrained('compensation_vouchers', 'voucher_id');
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('balance_after');
            $table->string('type', 30);
            $table->text('note');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['wallet_entries', 'compensation_vouchers', 'wallet_accounts', 'dispute_messages', 'dispute_participants', 'disputes', 'product_reviews', 'inspection_media', 'inspection_chat_presence', 'inspection_chat_messages'] as $table) Schema::dropIfExists($table);
    }
};
