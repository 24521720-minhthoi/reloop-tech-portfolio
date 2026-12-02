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
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->uuid('transaction_id')->primary();
            $table->foreignUuid('payment_id')->constrained('payments', 'payment_id')->cascadeOnDelete();
            $table->string('transaction_code', 100);
            $table->string('provider', 50);
            $table->decimal('amount', 15, 0);
            $table->string('status', 30);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
    }
};
