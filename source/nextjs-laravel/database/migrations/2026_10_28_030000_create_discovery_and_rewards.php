<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('expert_articles', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('slug')->unique(); $t->string('title'); $t->string('category', 80); $t->text('summary'); $t->text('body'); $t->json('sources'); $t->foreignUuid('author_id')->nullable()->constrained('users', 'user_id'); $t->boolean('published')->default(false); $t->timestamps(); });
        Schema::create('advice_conversations', function (Blueprint $t) { $t->uuid('id')->primary(); $t->foreignUuid('user_id')->constrained('users', 'user_id'); $t->foreignUuid('listing_id')->nullable()->constrained('listings', 'listing_id'); $t->string('status', 20)->default('OPEN'); $t->timestamps(); });
        Schema::create('advice_messages', function (Blueprint $t) { $t->id(); $t->foreignUuid('conversation_id')->constrained('advice_conversations'); $t->foreignUuid('user_id')->constrained('users', 'user_id'); $t->uuid('client_key'); $t->text('body'); $t->timestamps(); $t->unique(['conversation_id', 'user_id', 'client_key']); });
        Schema::create('learning_attempts', function (Blueprint $t) { $t->uuid('id')->primary(); $t->foreignUuid('user_id')->constrained('users', 'user_id'); $t->date('day'); $t->json('questions'); $t->json('answers')->nullable(); $t->unsignedTinyInteger('score')->nullable(); $t->timestamp('submitted_at')->nullable(); $t->boolean('spun')->default(false); $t->timestamps(); $t->unique(['user_id', 'day']); });
        Schema::create('reward_campaign_days', function (Blueprint $t) { $t->date('day')->primary(); $t->unsignedInteger('awarded')->default(0); $t->unsignedInteger('spins')->default(0); });
        Schema::create('learning_rewards', function (Blueprint $t) { $t->uuid('id')->primary(); $t->foreignUuid('attempt_id')->unique()->constrained('learning_attempts'); $t->foreignUuid('user_id')->constrained('users', 'user_id'); $t->string('kind', 20); $t->unsignedInteger('amount'); $t->string('code', 40)->unique(); $t->string('status', 20)->default('ISSUED'); $t->timestamp('expires_at'); $t->foreignUuid('order_id')->nullable()->constrained('orders', 'order_id'); $t->timestamps(); });
        Schema::table('wallet_entries', function (Blueprint $t) { $t->uuid('dispute_id')->nullable()->change(); $t->foreignUuid('learning_reward_id')->nullable()->unique()->constrained('learning_rewards'); });
        Schema::table('orders', function (Blueprint $t) { $t->unsignedInteger('shipping_discount')->default(0); $t->foreignUuid('learning_reward_id')->nullable()->unique()->constrained('learning_rewards'); });
        Schema::table('trade_in_requests', fn(Blueprint $t)=>$t->json('preliminary_basis')->nullable());
    }
    public function down(): void
    {
        Schema::table('trade_in_requests',fn(Blueprint $t)=>$t->dropColumn('preliminary_basis'));
        Schema::table('orders', function (Blueprint $t) { $t->dropConstrainedForeignId('learning_reward_id'); $t->dropColumn('shipping_discount'); });
        Schema::table('wallet_entries', fn (Blueprint $t) => $t->dropConstrainedForeignId('learning_reward_id'));
        foreach (['learning_rewards', 'reward_campaign_days', 'learning_attempts', 'advice_messages', 'advice_conversations', 'expert_articles'] as $name) Schema::dropIfExists($name);
    }
};
