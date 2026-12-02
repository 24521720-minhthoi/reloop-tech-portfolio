<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void {
        Schema::create('shipping_quotes',function(Blueprint $t){
            $t->uuid('id')->primary();$t->foreignUuid('user_id')->constrained('users','user_id')->cascadeOnDelete();
            $t->string('mode',30);$t->string('fingerprint',64);$t->unsignedInteger('fee');$t->json('details');$t->timestamp('expires_at')->index();$t->timestamps();
        });
        Schema::table('orders',function(Blueprint $t){$t->foreignUuid('shipping_quote_id')->nullable()->constrained('shipping_quotes')->nullOnDelete();});
        Schema::create('carrier_shipments',function(Blueprint $t){
            $t->uuid('id')->primary();$t->foreignUuid('order_id')->unique()->constrained('orders','order_id')->cascadeOnDelete();
            $t->string('mode',30);$t->string('partner_reference',100)->unique();$t->string('carrier_code',150)->nullable()->unique();
            $t->string('status',40)->default('PREPARING');$t->integer('carrier_status')->nullable();$t->string('operation',30)->nullable();
            $t->unsignedInteger('cod_amount')->default(0);$t->unsignedInteger('quoted_fee')->default(0);$t->unsignedInteger('actual_fee')->nullable();
            $t->json('parcel');$t->json('request_data')->nullable();$t->string('last_error',255)->nullable();
            $t->timestamp('carrier_updated_at')->nullable();$t->timestamp('synced_at')->nullable();$t->timestamp('reconciled_at')->nullable();$t->timestamps();
        });
        Schema::create('carrier_events',function(Blueprint $t){
            $t->id();$t->foreignUuid('shipment_id')->constrained('carrier_shipments')->cascadeOnDelete();$t->string('dedupe_key',64)->unique();
            $t->integer('carrier_status');$t->string('status',40);$t->string('source',40);$t->string('note',500)->nullable();$t->boolean('applied');$t->timestamp('occurred_at');$t->timestamps();
        });
    }
    public function down():void {
        Schema::dropIfExists('carrier_events');Schema::dropIfExists('carrier_shipments');
        Schema::table('orders',fn(Blueprint $t)=>$t->dropConstrainedForeignId('shipping_quote_id'));Schema::dropIfExists('shipping_quotes');
    }
};
