<?php
namespace App\Events;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
class AdviceUpdated implements ShouldBroadcastNow
{
    public function __construct(public string $conversationId) {}
    public function broadcastOn(): array { return [new PrivateChannel('advice.'.$this->conversationId)]; }
    public function broadcastAs(): string { return 'AdviceUpdated'; }
    public function broadcastWith(): array { return ['conversation_id' => $this->conversationId]; }
}
