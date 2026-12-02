<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalog_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('file_name');
            $table->char('sha256', 64)->unique();
            $table->uuid('created_by');
            $table->string('status', 20)->default('PREVIEW');
            $table->json('summary');
            $table->timestamp('committed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('catalog_source_offers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('source_key', 64)->unique();
            $table->string('title');
            $table->string('brand', 100);
            $table->string('category', 100);
            $table->string('availability', 20)->index();
            $table->boolean('needs_review')->default(false)->index();
            $table->foreignId('model_id')->nullable()->constrained('product_models', 'model_id')->nullOnDelete();
            // Exact normalized variant data lives here, not in legacy integer specifications.
            $table->decimal('ram_gb', 12, 4)->nullable();
            $table->decimal('storage_gb', 12, 4)->nullable();
            $table->json('payload');
            $table->json('issues');
            $table->uuid('demo_listing_id')->nullable()->unique();
            $table->foreign('demo_listing_id')->references('listing_id')->on('listings')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('catalog_import_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('import_id')->constrained('catalog_imports');
            $table->unsignedInteger('row_number');
            $table->char('source_key', 64)->nullable()->index();
            $table->string('status', 20)->index();
            $table->json('raw_data');
            $table->json('normalized_data');
            $table->json('issues');
            $table->foreignUuid('offer_id')->nullable()->constrained('catalog_source_offers')->nullOnDelete();
            $table->timestamps();
            $table->unique(['import_id', 'row_number']);
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('catalog_source_offers')->whereNotNull('demo_listing_id')->exists()) {
            throw new RuntimeException('Không xóa lịch sử nguồn khi còn máy demo liên kết.');
        }
        Schema::dropIfExists('catalog_import_rows');
        Schema::dropIfExists('catalog_source_offers');
        Schema::dropIfExists('catalog_imports');
    }
};
