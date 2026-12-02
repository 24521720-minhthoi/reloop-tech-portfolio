<?php
namespace App\Events;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
class InspectionChatMessageSent implements ShouldBroadcastNow
{
    public function __construct(public string $requestId, public ?int $messageId = null) {}
    public function broadcastOn(): array { return [new PrivateChannel('trade-in-order.'.$this->requestId)]; }
    public function broadcastAs(): string { return 'InspectionChatMessageSent'; }
    // Content is fetched with fresh API authorization, even on an old socket.
    public function broadcastWith(): array { return ['request_id' => $this->requestId, 'message_id' => $this->messageId]; }
}
