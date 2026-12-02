<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('order_cancellations', function (Blueprint $table) {
            $table->uuid('cancellation_id')->primary();
            $table->foreignUuid('order_id')->unique()->constrained('orders', 'order_id')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users', 'user_id');
            $table->string('mode', 30); $table->string('status', 30);
            $table->string('reason', 50); $table->text('note')->nullable();
            $table->text('review_note')->nullable(); $table->foreignUuid('reviewed_by')->nullable()->constrained('users', 'user_id')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('carrier_reference')->nullable();
            $table->string('return_status', 30)->default('NOT_REQUIRED');
            $table->string('receipt_reference')->nullable(); $table->timestamp('received_at')->nullable();
            $table->decimal('refund_amount', 15, 0)->default(0); $table->string('refund_status', 30)->default('NOT_REQUIRED');
            $table->string('refund_reference')->nullable()->unique(); $table->timestamp('refunded_at')->nullable();
            $table->json('events')->nullable(); $table->timestamps();
        });
        Schema::table('reservations', fn (Blueprint $table) => $table->foreignUuid('order_id')->nullable()->constrained('orders', 'order_id')->nullOnDelete());
        DB::table('reservations')->where('status', 'ACTIVE')->orderBy('reservation_id')->each(function ($reservation) {
            $order = DB::table('orders')->join('order_items', 'orders.order_id', '=', 'order_items.order_id')
                ->where('orders.buyer_id', $reservation->buyer_id)->where('order_items.listing_id', $reservation->listing_id)
                ->where('orders.status', 'PENDING_PAYMENT')->where('orders.created_at', '>=', $reservation->created_at)
                ->orderByDesc('orders.created_at')->value('orders.order_id');
            if ($order) DB::table('reservations')->where('reservation_id', $reservation->reservation_id)->update(['order_id' => $order]);
        });
    }
    public function down(): void
    {
        Schema::table('reservations', fn (Blueprint $table) => $table->dropConstrainedForeignId('order_id'));
        Schema::dropIfExists('order_cancellations');
    }
};
