<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up():void
    {
        Schema::table('trade_in_requests',function(Blueprint $t){$t->json('carrier_pickup_address')->nullable();$t->json('carrier_return_address')->nullable();$t->unsignedInteger('carrier_address_version')->default(0);});
        Schema::table('carrier_shipments',function(Blueprint $t){
            $t->uuid('order_id')->nullable()->change();
            $t->foreignUuid('trade_request_id')->nullable()->constrained('trade_in_requests','request_id')->cascadeOnDelete();
            $t->string('direction',20)->nullable();$t->unsignedInteger('attempt')->default(1);
            $t->foreignUuid('shipping_quote_id')->nullable()->constrained('shipping_quotes')->nullOnDelete();
            $t->unique(['trade_request_id','direction','attempt'],'carrier_trade_direction_attempt_unique');
        });
    }
    public function down():void
    {
        if(DB::table('carrier_shipments')->whereNotNull('trade_request_id')->exists())throw new RuntimeException('Không rollback khi còn lịch sử vận đơn C2B. Sao lưu và xử lý dữ liệu trước.');
        Schema::table('carrier_shipments',function(Blueprint $t){$t->dropUnique('carrier_trade_direction_attempt_unique');$t->dropConstrainedForeignId('shipping_quote_id');$t->dropConstrainedForeignId('trade_request_id');$t->dropColumn(['direction','attempt']);});
        Schema::table('carrier_shipments',fn(Blueprint $t)=>$t->uuid('order_id')->nullable(false)->change());
        Schema::table('trade_in_requests',fn(Blueprint $t)=>$t->dropColumn(['carrier_pickup_address','carrier_return_address','carrier_address_version']));
    }
};
