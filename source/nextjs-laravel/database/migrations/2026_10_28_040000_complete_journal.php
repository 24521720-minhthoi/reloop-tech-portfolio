<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('expert_articles',function(Blueprint $t){$t->string('section',30)->default('phones');$t->json('tags')->nullable();$t->string('cover_image')->nullable();$t->string('cover_alt')->nullable();$t->boolean('featured')->default(false);$t->unsignedBigInteger('views_count')->default(0);});
        Schema::create('article_reads',function(Blueprint $t){$t->id();$t->foreignUuid('article_id')->constrained('expert_articles')->cascadeOnDelete();$t->date('day');$t->string('reader_hash',64);$t->unique(['article_id','day','reader_hash']);});
        Schema::create('newsletter_subscriptions',function(Blueprint $t){$t->uuid('id')->primary();$t->string('email',254)->unique();$t->string('status',24)->default('PENDING');$t->json('topics')->nullable();$t->json('pending_topics')->nullable();$t->string('confirmation_hash',64)->nullable()->index();$t->timestamp('confirmation_expires_at')->nullable();$t->string('unsubscribe_hash',64)->nullable()->index();$t->timestamp('last_requested_at')->nullable();$t->timestamp('confirmed_at')->nullable();$t->timestamp('unsubscribed_at')->nullable();$t->timestamp('welcome_sent_at')->nullable();$t->timestamp('consented_at')->nullable();$t->string('consent_version')->default('journal-v1');$t->timestamps();});
    }
    public function down():void {Schema::dropIfExists('newsletter_subscriptions');Schema::dropIfExists('article_reads');Schema::table('expert_articles',fn(Blueprint $t)=>$t->dropColumn(['section','tags','cover_image','cover_alt','featured','views_count']));}
};
