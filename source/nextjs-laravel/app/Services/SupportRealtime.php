<?php
namespace App\Services;
use Illuminate\Support\Facades\Log;
class SupportRealtime
{
    public static function emit(object $event): void
    {
        try { event($event); } catch (\Throwable $error) {
            // A socket outage must not roll back an already saved message.
            Log::warning('Realtime notification unavailable; saved data remains readable.', ['event' => get_class($event), 'reason' => $error->getMessage()]);
        }
    }
}
