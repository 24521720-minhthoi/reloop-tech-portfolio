<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('assistant_threads',function(Blueprint $t){$t->uuid('id')->primary();$t->foreignUuid('user_id')->nullable()->constrained('users','user_id')->cascadeOnDelete();$t->string('guest_hash',64)->nullable();$t->string('status',30)->default('BOT');$t->foreignUuid('handoff_id')->nullable()->constrained('advice_conversations')->nullOnDelete();$t->timestamp('expires_at')->index();$t->timestamps();});
        Schema::create('assistant_messages',function(Blueprint $t){$t->id();$t->foreignUuid('thread_id')->constrained('assistant_threads')->cascadeOnDelete();$t->string('role',15);$t->uuid('client_key')->nullable();$t->unsignedBigInteger('reply_to')->nullable()->unique();$t->string('status',20)->default('COMPLETED');$t->text('body');$t->json('payload')->nullable();$t->boolean('helpful')->nullable();$t->unsignedInteger('latency_ms')->nullable();$t->timestamps();$t->unique(['thread_id','client_key']);});
    }
    public function down():void {Schema::dropIfExists('assistant_messages');Schema::dropIfExists('assistant_threads');}
};
