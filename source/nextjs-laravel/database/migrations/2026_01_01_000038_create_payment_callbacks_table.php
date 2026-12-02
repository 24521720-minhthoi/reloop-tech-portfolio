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
        Schema::create('payment_callbacks', function (Blueprint $table) {
            $table->uuid('callback_id')->primary();
            $table->foreignUuid('transaction_id')->constrained('payment_transactions', 'transaction_id')->cascadeOnDelete();
            $table->string('idempotency_key', 255)->unique();
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->string('status', 30);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_callbacks');
    }
};
