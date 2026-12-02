<?php
namespace App\Events;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
class DisputeUpdated implements ShouldBroadcastNow
{
    public function __construct(public string $disputeId) {}
    public function broadcastOn(): array { return [new PrivateChannel('dispute.'.$this->disputeId)]; }
    public function broadcastAs(): string { return 'DisputeUpdated'; }
    public function broadcastWith(): array { return ['dispute_id' => $this->disputeId]; }
}
