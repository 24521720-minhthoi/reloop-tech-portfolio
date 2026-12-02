<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sepay_webhook_events', function (Blueprint $table) {
            $table->string('gateway', 50)->nullable();
            $table->string('transfer_reference', 22)->nullable()->index();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users', 'user_id')->nullOnDelete();
            $table->string('review_note', 1000)->nullable();
            $table->index(['mode', 'reference']);
            $table->index(['mode', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('sepay_webhook_events', function (Blueprint $table) {
            $table->dropForeign(['reviewed_by']);
            $table->dropIndex(['transfer_reference']);
            $table->dropIndex(['mode', 'reference']);
            $table->dropIndex(['mode', 'status', 'created_at']);
            $table->dropColumn(['gateway', 'transfer_reference', 'reviewed_at', 'reviewed_by', 'review_note']);
        });
    }
};
