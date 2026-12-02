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
        Schema::create('order_items', function (Blueprint $table) {
            $table->uuid('order_item_id')->primary();
            $table->foreignUuid('order_id')->constrained('orders', 'order_id')->cascadeOnDelete();
            $table->foreignUuid('listing_id')->constrained('listings', 'listing_id')->cascadeOnDelete();
            $table->decimal('price_at_purchase', 15, 0);
            $table->foreignUuid('passport_version_id')->constrained('passport_versions', 'version_id')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
