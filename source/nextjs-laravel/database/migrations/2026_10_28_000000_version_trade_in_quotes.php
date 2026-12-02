<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('valuations', function (Blueprint $table) {
            $table->foreignUuid('request_id')->nullable()->constrained('trade_in_requests', 'request_id')->cascadeOnDelete();
            $table->unsignedInteger('revision_number')->default(1);
            $table->foreignUuid('previous_valuation_id')->nullable()->constrained('valuations', 'valuation_id')->nullOnDelete();
            $table->foreignUuid('issued_by')->nullable()->constrained('users', 'user_id')->nullOnDelete();
            $table->string('issuer_name')->nullable();
            $table->text('revision_reason')->nullable();
        });
        // Preserve existing amounts/decisions and give every historical quote a stable order.
        DB::table('trade_in_requests')->orderBy('request_id')->each(function ($trade) {
            $quotes = DB::table('valuations')->join('inspections', 'valuations.inspection_id', '=', 'inspections.inspection_id')
                ->where('inspections.request_id', $trade->request_id)->orderBy('valuations.created_at')->orderBy('valuations.valuation_id')
                ->select('valuations.*', 'inspections.inspector_id')->get();
            $previous = null;
            foreach ($quotes as $index => $quote) {
                DB::table('valuations')->where('valuation_id', $quote->valuation_id)->update([
                    'request_id' => $trade->request_id, 'revision_number' => $index + 1, 'previous_valuation_id' => $previous,
                    'issued_by' => $quote->inspector_id, 'issuer_name' => DB::table('users')->where('user_id', $quote->inspector_id)->value('full_name'),
                    'revision_reason' => $index === 0 ? 'Báo giá sau kiểm định.' : 'Báo giá lịch sử được lưu trước khi áp dụng quản lý phiên bản.',
                ]);
                $previous = $quote->valuation_id;
            }
        });
        Schema::table('valuations', fn (Blueprint $table) => $table->unique(['request_id', 'revision_number'], 'valuations_request_revision_unique'));
    }

    public function down(): void
    {
        Schema::table('valuations', function (Blueprint $table) {
            $table->dropUnique('valuations_request_revision_unique');
            $table->dropConstrainedForeignId('previous_valuation_id');
            $table->dropConstrainedForeignId('issued_by');
            $table->dropConstrainedForeignId('request_id');
            $table->dropColumn(['revision_number', 'issuer_name', 'revision_reason']);
        });
    }
};
