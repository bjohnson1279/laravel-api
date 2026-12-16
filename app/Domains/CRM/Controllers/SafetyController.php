<?php
namespace App\Domains\CRM\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

/**
 * Feature #27: OSHA/EPA safety checklists. Authenticated adapter; policy lives in
 * PostgreSQL safety_api (roles, applicable checklists, PPE photo rule, job start gate).
 */
class SafetyController extends CallbackController
{
    /** PPE photos are data URLs of up to 2 MB. */
    public const MAX_BODY = 2600000;

    private const STATUS = [
        'P0400' => 400,
        'P0401' => 401,
        'P0403' => 403,
        'P0404' => 404,
        'P0409' => 409,
        'P0503' => 503,
        '22P02' => 400,
        '22007' => 400,
        '22008' => 400,
        '22023' => 400,
        '23502' => 400,
        '23514' => 400,
        '23505' => 409,
    ];

    public function handle(Request $request, string $path = '')
    {
        [$tenant, $actor] = $this->actor($request);
        abort_if(strlen($request->getContent()) > self::MAX_BODY, 413, 'Request too large');
        $method = $request->method();
        $path = trim($path, '/');
        $body = $method === 'GET' ? $request->query() : $request->json()->all();
        $uuid = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
        $action = [
            'GET:checklists' => 'checklists',
            'POST:checklists' => 'save_checklist',
            'GET:logs' => 'logs',
            'GET:summary' => 'summary',
        ][$method . ':' . $path] ?? null;

        if (!$action && $method === 'POST' && preg_match("/^checklists\\/($uuid)$/i", $path, $m)) {
            [$action, $body['id']] = ['save_checklist', $m[1]];
        } elseif (!$action && $method === 'GET' && preg_match("/^logs\\/($uuid)$/i", $path, $m)) {
            [$action, $body['id']] = ['log', $m[1]];
        } elseif (!$action && preg_match("/^jobs\\/($uuid)\\/(requirements|logs)$/i", $path, $m)) {
            $action = ['GET:requirements' => 'requirements', 'POST:logs' => 'submit'][$method . ':' . $m[2]] ?? null;
            $body['job_id'] = $m[1];
        }

        abort_unless($action, 404, 'Safety endpoint not found');
        try {
            $row = DB::transaction(fn () => DB::selectOne(
                'SELECT safety_api(CAST(? AS text),CAST(? AS uuid),CAST(? AS uuid),CAST(? AS jsonb)) AS result',
                [$action, $tenant, $actor, json_encode((object) $body, JSON_THROW_ON_ERROR)]
            ));
            return response()->json(json_decode($row->result, true), 200, ['Cache-Control' => 'no-store']);
        } catch (QueryException $e) {
            $code = $e->errorInfo[0] ?? '';
            $status = self::STATUS[$code] ?? 500;
            return response()->json(['error' => $status === 500 ? 'Safety request failed' : (self::policyMessage($code, $e->errorInfo[2] ?? null) ?? 'Safety request denied or invalid; reload if it changed')], $status);
        }
    }

    /** safety_api raises P04xx errors with messages written for the technician; pass only those through. */
    public static function policyMessage(string $code, $driverMessage): ?string
    {
        if (!str_starts_with($code, 'P04') || !is_string($driverMessage)) {
            return null;
        }
        $line = trim(strtok($driverMessage, "\n") ?: '');
        $line = trim(preg_replace('/^ERROR:\s*/', '', $line));
        return $line === '' ? null : $line;
    }
}
