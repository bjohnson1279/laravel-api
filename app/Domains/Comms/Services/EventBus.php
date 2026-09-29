<?php

namespace App\Domains\Comms\Services;

use Illuminate\Support\Facades\Cache;

class EventBus
{
    public static function broadcastEvent(string $eventName, array $payload)
    {
        $id = Cache::increment('event_bus_cursor');
        if ($id === null || $id === false) {
            Cache::put('event_bus_cursor', 1, 86400);
            $id = 1;
        }

        Cache::put("event_bus_item_{$id}", [
            'event' => $eventName,
            'payload' => $payload,
            'timestamp' => now()->timestamp,
        ], 60); // Store event for 60 seconds
    }
}
