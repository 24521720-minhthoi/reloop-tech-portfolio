<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->uuid('address_id')->primary();
            $table->foreignUuid('user_id')->constrained('users', 'user_id')->cascadeOnDelete();
            $table->string('label', 60)->default('Nhà riêng');
            $table->string('name', 120);
            $table->string('phone', 30);
            $table->string('province', 120);
            $table->string('ward', 120);
            $table->string('address', 500);
            $table->unsignedInteger('province_id')->nullable();
            $table->unsignedInteger('ward_id')->nullable();
            $table->unsignedInteger('district_id')->nullable();
            $table->string('ward_code', 30)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'is_default']);
        });

        Schema::create('customer_wishlist', function (Blueprint $table) {
            $table->uuid('wishlist_id')->primary();
            $table->foreignUuid('user_id')->constrained('users', 'user_id')->cascadeOnDelete();
            $table->foreignUuid('listing_id')->constrained('listings', 'listing_id')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'listing_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_wishlist');
        Schema::dropIfExists('customer_addresses');
    }
};
