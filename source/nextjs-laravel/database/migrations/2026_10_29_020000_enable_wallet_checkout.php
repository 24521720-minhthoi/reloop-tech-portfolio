<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->unsignedBigInteger('wallet_applied')->default(0));
        Schema::table('order_items', fn (Blueprint $t) => $t->unsignedBigInteger('wallet_applied')->default(0));
        Schema::table('order_returns', fn (Blueprint $t) => $t->unsignedBigInteger('wallet_refund_amount')->default(0));
        Schema::table('wallet_entries', function (Blueprint $t) {
            $t->foreignUuid('order_id')->nullable()->constrained('orders', 'order_id');
            $t->string('operation_key', 100)->nullable()->unique();
            $t->string('direction', 6)->default('CREDIT');
        });
    }

    public function down(): void
    {
        Schema::table('wallet_entries', function (Blueprint $t) {
            $t->dropConstrainedForeignId('order_id');
            $t->dropUnique(['operation_key']);
            $t->dropColumn(['operation_key', 'direction']);
        });
        Schema::table('order_returns', fn (Blueprint $t) => $t->dropColumn('wallet_refund_amount'));
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('wallet_applied'));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('wallet_applied'));
    }
};
