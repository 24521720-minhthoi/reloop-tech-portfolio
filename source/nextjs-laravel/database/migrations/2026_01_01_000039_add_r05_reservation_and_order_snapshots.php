<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->json('snapshot_data')->nullable()->after('status');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('product_name', 255)->nullable()->after('passport_version_id');
            $table->string('device_passport_code', 255)->nullable()->after('product_name');
            $table->decimal('unit_price', 15, 0)->nullable()->after('device_passport_code');
            $table->string('serial_number', 100)->nullable()->after('device_passport_code');
            $table->string('grade', 50)->nullable()->after('serial_number');
            $table->json('specs_snapshot')->nullable()->after('grade');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn([
                'product_name',
                'device_passport_code',
                'unit_price',
                'serial_number',
                'grade',
                'specs_snapshot',
            ]);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('snapshot_data');
        });
    }
};
