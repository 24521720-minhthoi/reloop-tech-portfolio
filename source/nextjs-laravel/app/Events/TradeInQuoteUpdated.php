<?php
namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class TradeInQuoteUpdated implements ShouldBroadcastNow
{
    public function __construct(public string $requestId) {}
    public function broadcastOn(): array { return [new PrivateChannel('trade-in-order.'.$this->requestId)]; }
    public function broadcastAs(): string { return 'TradeInQuoteUpdated'; }
    public function broadcastWith(): array { return ['request_id' => $this->requestId]; }
}
