<?php

namespace App\Domains\Comms\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Cache;

class EventController extends Controller
{
    public function stream(\Illuminate\Http\Request $request)
    {
        return response()->stream(function () use ($request) {
            // Give the client a bit of time to read events in the past (up to 10 events) or start fresh
            $deadline = time() + 60;
            $lastId = Cache::get('event_bus_cursor', 0);

            while (true) {
                if (time() >= $deadline) {
                    $check = (new \App\Http\Middleware\AuthenticateSession)->handle($request, fn() => response('',204));
                    if ($check->getStatusCode() !== 204) break;
                    $deadline = time() + 60;
                }
                if (connection_aborted()) {
                    break;
                }

                $currentCursor = Cache::get('event_bus_cursor', 0);

                if ($currentCursor > $lastId) {
                    for ($i = $lastId + 1; $i <= $currentCursor; $i++) {
                        $event = Cache::get("event_bus_item_{$i}");
                        if ($event && ($event['tenant_id'] ?? null) === $request->attributes->get('tenant_id')) {
                            $data = json_encode($event['payload']);
                            echo "event: {$event['event']}\n";
                            echo "data: {$data}\n\n";
                            ob_flush();
                            flush();
                        }
                    }
                    $lastId = $currentCursor;
                } else {
                    echo ": keep-alive\n\n";
                    ob_flush();
                    flush();
                }

                sleep(1);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
