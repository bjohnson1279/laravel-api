<?php
namespace App\Domains\CRM\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

/**
 * Feature #24: projected recurring visits and visit reminder settings. Authenticated
 * adapter; policy lives in PostgreSQL visit_calendar_api.
 */
class VisitCalendarController extends CallbackController
{
    public const MAX_BODY = 10000;

    private const STATUS = [
        'P0400' => 400,
        'P0401' => 401,
        'P0403' => 403,
        'P0404' => 404,
        'P0409' => 409,
        '22P02' => 400,
        '22007' => 400,
        '22008' => 400,
        '22023' => 400,
        '23502' => 400,
        '23514' => 400,
    ];

    public function handle(Request $request, string $path = '')
    {
        [$tenant, $actor] = $this->actor($request);
        abort_if(strlen($request->getContent()) > self::MAX_BODY, 413, 'Request too large');
        $method = $request->method();
        $action = [
            'GET:projected' => 'projected',
            'GET:settings' => 'settings',
            'PUT:settings' => 'save_settings',
        ][$method . ':' . trim($path, '/')] ?? null;
        abort_unless($action, 404, 'Visit calendar endpoint not found');
        $body = $method === 'GET' ? $request->query() : $request->json()->all();
        try {
            $row = DB::transaction(fn () => DB::selectOne(
                'SELECT visit_calendar_api(CAST(? AS text),CAST(? AS uuid),CAST(? AS uuid),CAST(? AS jsonb)) AS result',
                [$action, $tenant, $actor, json_encode((object) $body, JSON_THROW_ON_ERROR)]
            ));
            return response()->json(json_decode($row->result, true), 200, ['Cache-Control' => 'no-store']);
        } catch (QueryException $e) {
            $code = $e->errorInfo[0] ?? '';
            $status = self::STATUS[$code] ?? 500;
            return response()->json(['error' => $status === 500 ? 'Visit calendar request failed' : (self::policyMessage($code, $e->errorInfo[2] ?? null) ?? 'Invalid visit calendar request')], $status);
        }
    }

    /** visit_calendar_api raises P04xx errors with user-facing messages; pass only those through. */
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
