<?php

namespace App\Domains\Comms\Services;

use Illuminate\Support\Facades\Cache;

class EventBus
{
    public static function broadcastEvent(string $eventName, array $payload, ?string $tenantId = null)
    {
        $id = Cache::increment('event_bus_cursor');
        if ($id === null || $id === false) {
            Cache::put('event_bus_cursor', 1, 86400);
            $id = 1;
        }

        $resolvedTenantId = $tenantId
            ?? ($payload['tenant_id'] ?? null)
            ?? ($payload['tenantId'] ?? null);

        Cache::put("event_bus_item_{$id}", [
            'event' => $eventName,
            'payload' => $payload,
            'tenant_id' => $resolvedTenantId,
            'timestamp' => now()->timestamp,
        ], 60); // Store event for 60 seconds
    }
}
