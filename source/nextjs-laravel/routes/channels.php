<?php
use App\Models\{Dispute, TradeInRequest, User};
use App\Services\{DisputeService, InspectionChatService};
use Illuminate\Support\Facades\Broadcast;
Broadcast::channel('advice.{id}', function (User $user, string $id) {
    $row=\App\Models\AdviceConversation::find($id);
    return $row && ($row->user_id===$user->user_id || $user->hasRole(['ADMIN','INSPECTOR']));
});

Broadcast::channel('trade-in-order.{id}', function (User $user, string $id) {
    $trade = TradeInRequest::with('latestInspection')->find($id);
    return $trade && app(InspectionChatService::class)->canAccess($user, $trade);
});
Broadcast::channel('dispute.{id}', function (User $user, string $id) {
    $case = Dispute::with('inspection')->find($id);
    return $case && app(DisputeService::class)->canAccess($user, $case);
});
