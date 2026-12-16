<?php
namespace App\Domains\CRM\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class Phase9Controller extends CallbackController
{
    public function handleFleet(Request $request, string $path = '')
    {
        return $this->dispatchRpc($request, 'fleet_api', $path, [
            'GET:vehicles' => 'list_vehicles',
            'POST:vehicles' => 'create_vehicle',
            'GET:maintenance' => 'list_maintenance',
            'GET:dashboard' => 'dashboard',
        ], [
            '/^vehicles\/([0-9a-f-]{36})\/maintenance$/i' => ['POST' => 'log_maintenance'],
            '/^vehicles\/([0-9a-f-]{36})\/telematics$/i' => ['POST' => 'ingest_telematics'],
        ]);
    }

    public function handleTriage(Request $request, string $path = '')
    {
        return $this->dispatchRpc($request, 'triage_api', $path, [
            'GET:articles' => 'list_articles',
            'POST:articles' => 'upsert_article',
            'POST:message' => 'triage',
            'GET:sessions' => 'list_sessions',
        ], [
            '/^sessions\/([0-9a-f-]{36})\/handoff$/i' => ['POST' => 'handoff_to_csr'],
        ]);
    }

    public function handleVoip(Request $request, string $path = '')
    {
        return $this->dispatchRpc($request, 'voip_api', $path, [
            'GET:config' => 'dialer_config',
            'POST:calls' => 'initiate_call',
            'GET:calls' => 'list_calls',
        ], [
            '/^calls\/([0-9a-f-]{36})\/complete$/i' => ['POST' => 'complete_call'],
        ]);
    }

    public function handleOfflineSync(Request $request, string $path = '')
    {
        return $this->dispatchRpc($request, 'offline_sync_api', $path, [
            'GET:map-packs' => 'list_map_packs',
            'POST:map-packs' => 'upsert_map_pack',
            'POST:route-bundle' => 'prepare_route_bundle',
            'GET:route-bundle' => 'get_route_bundle',
            'POST:events' => 'sync_events',
        ], []);
    }

    private function dispatchRpc(Request $request, string $rpc, string $path, array $exact, array $patterns)
    {
        [$tenant, $actor] = $this->actor($request);
        abort_if(strlen($request->getContent()) > 200000, 413, 'Request too large');
        $method = $request->method();
        $path = trim($path, '/');
        $body = $method === 'GET' ? $request->query() : $request->json()->all();

        $action = $exact[$method . ':' . $path] ?? null;
        if (!$action) {
            foreach ($patterns as $regex => $methodMap) {
                if (isset($methodMap[$method]) && preg_match($regex, $path, $m)) {
                    $body['id'] = $m[1];
                    $action = $methodMap[$method];
                    break;
                }
            }
        }

        abort_unless($action, 404, 'Endpoint not found');
        try {
            $row = DB::transaction(fn () => DB::selectOne(
                "SELECT {$rpc}(CAST(? AS text),CAST(? AS uuid),CAST(? AS uuid),CAST(? AS jsonb)) AS result",
                [$action, $tenant, $actor, json_encode((object) $body, JSON_THROW_ON_ERROR)]
            ));
            return response()->json(json_decode($row->result, true), 200, ['Cache-Control' => 'no-store']);
        } catch (QueryException $e) {
            $status = [
                'P0400' => 400, 'P0401' => 401, 'P0403' => 403, 'P0404' => 404, 'P0409' => 409, 'P0503' => 503,
                '22P02' => 400, '22007' => 400, '22008' => 400, '22023' => 400, '23502' => 400, '23514' => 400, '23505' => 409,
            ][$e->errorInfo[0] ?? ''] ?? 500;
            return response()->json(['error' => $status === 500 ? 'Operation failed' : 'Request denied or invalid'], $status);
        }
    }
}
