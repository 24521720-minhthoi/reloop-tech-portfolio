<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('sepay_webhook_events',function(Blueprint $t){
            $t->id();$t->string('mode',10);$t->string('sepay_id',30);$t->unique(['mode','sepay_id']);$t->string('fingerprint',64);
            $t->string('status',40);$t->string('transfer_type',10);$t->unsignedBigInteger('amount');$t->string('account_last_four',4)->nullable();
            $t->string('reference',100)->nullable();$t->foreignUuid('transaction_id')->nullable()->constrained('payment_transactions','transaction_id')->nullOnDelete();$t->timestamps();
        });
    }
    public function down():void{Schema::dropIfExists('sepay_webhook_events');}
};
